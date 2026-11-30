<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\InventoryLog;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InventoryService
{
    public function __construct(
        private readonly PricingService $pricingService
    ) {}

    public function stockIn(
        int $branchId,
        int $medicineId,
        int $quantity,
        float $purchasePrice,
        float $mrp,
        float $discountOnPurchase,
        ?string $reason = null,
        ?string $batchNumber = null,
        ?string $mfgDate = null,
        ?string $expiryDate = null,
        ?Model $source = null,
    ): InventoryBatch {
        $mfgDate = filled($mfgDate) ? $mfgDate : null;
        $expiryDate = filled($expiryDate) ? $expiryDate : null;

        $inventory = Inventory::firstOrCreate([
            'branch_id' => $branchId,
            'medicine_id' => $medicineId,
        ]);

        $batchQuery = $inventory->batches()
            ->where('status', 'active')
            ->where('mrp', $mrp)
            ->where('unit_purchase_price', $purchasePrice);

        $batchNumber === null
            ? $batchQuery->whereNull('batch_number')
            : $batchQuery->where('batch_number', $batchNumber);

        foreach (['mfg_date' => $mfgDate, 'expiry_date' => $expiryDate] as $column => $date) {
            $date === null
                ? $batchQuery->whereNull($column)
                : $batchQuery->whereDate($column, $date);
        }

        $batch = $batchQuery->lockForUpdate()->first();

        if ($batch) {
            $batch->increment('quantity', $quantity);
            $batch->increment('available_quantity', $quantity);
        } else {
            $batch = $inventory->batches()->create([
                'quantity' => $quantity,
                'available_quantity' => $quantity,
                'unit_purchase_price' => $purchasePrice,
                'mrp' => $mrp,
                'discount_on_purchase' => $discountOnPurchase,
                'batch_number' => $batchNumber,
                'mfg_date' => $mfgDate,
                'expiry_date' => $expiryDate,
                'status' => 'active',
            ]);
        }

        $this->log($batch, 'in', $quantity, $reason, $source);

        $medicine = Medicine::find($medicineId);
        if ($medicine) {
            // Update medicine prices if they are zero, or if the new purchase price is different
            $medicine->update([
                'purchase_price' => $purchasePrice,
                'discount_on_purchase' => $discountOnPurchase,
                'mrp' => $mrp,
            ]);
        }

        return $batch->fresh(['inventory', 'logs']);
    }

    /**
     * Deduct stock FIFO by earliest expiry. Expired and non-active batches are skipped
     * unless $includeExpired is set (manual write-offs of expired stock).
     *
     * @throws RuntimeException when the medicine is not stocked or stock is insufficient
     */
    public function stockOut(
        int $branchId,
        int $medicineId,
        int $quantity,
        ?string $reason = null,
        ?int $preferredBatchId = null,
        ?Model $source = null,
        bool $includeExpired = false,
    ): Inventory {
        if ($quantity < 1) {
            throw new RuntimeException('Stock-out quantity must be at least 1.');
        }

        return DB::transaction(function () use (
            $branchId,
            $medicineId,
            $quantity,
            $reason,
            $preferredBatchId,
            $source,
            $includeExpired
        ) {
            $inventory = Inventory::query()
                ->forBranch($branchId)
                ->where('medicine_id', $medicineId)
                ->lockForUpdate()
                ->first();

            if (! $inventory) {
                throw new RuntimeException('Medicine is not stocked in this branch.');
            }

            $remaining = $quantity;

            $batches = $this->deductionBatches($inventory, $preferredBatchId, $includeExpired);

            if ($batches->sum('available_quantity') < $quantity) {
                throw new RuntimeException('Insufficient stock in inventory.');
            }

            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }

                $deductQuantity = min($batch->available_quantity, $remaining);
                $batch->decrement('available_quantity', $deductQuantity);
                $this->log($batch, 'out', $deductQuantity, $reason, $source);

                $remaining -= $deductQuantity;
            }

            if ($remaining > 0) {
                throw new RuntimeException('Insufficient stock in selected batch.');
            }

            return $inventory->fresh();
        });
    }

    /**
     * Correct a manual (source-less) stock movement: its date, reason, quantity and,
     * for stock-in, its batch details. Rows are locked so concurrent edits cannot
     * corrupt batch quantities.
     *
     * @param  array{created_at?: mixed, reason?: ?string, quantity: int|string, batch_number?: ?string, mfg_date?: mixed, expiry_date?: mixed, mrp?: mixed}  $data
     *
     * @throws RuntimeException when the change would make a batch negative or the log is not manual
     */
    public function correctManualLog(InventoryLog $log, array $data): InventoryLog
    {
        return DB::transaction(function () use ($log, $data): InventoryLog {
            $log = InventoryLog::query()->lockForUpdate()->findOrFail($log->getKey());

            if ($log->source_type !== null) {
                throw new RuntimeException('Only manual stock adjustments can be edited.');
            }

            $log->created_at = $data['created_at'] ?? $log->created_at;
            $log->reason = $data['reason'] ?? $log->reason;

            $newQty = (int) $data['quantity'];
            $oldQty = $log->quantity;
            $oldBatch = InventoryBatch::query()->lockForUpdate()->findOrFail($log->inventory_batch_id);
            $inventory = $oldBatch->inventory;

            if ($log->type === 'in') {
                $newBatchNumber = array_key_exists('batch_number', $data) ? $data['batch_number'] : $oldBatch->batch_number;

                if ($oldBatch->batch_number !== $newBatchNumber) {
                    $newBatch = $inventory->batches()->where('batch_number', $newBatchNumber)->lockForUpdate()->first()
                        ?? $inventory->batches()->create([
                            'batch_number' => $newBatchNumber,
                            'quantity' => 0,
                            'available_quantity' => 0,
                            'mfg_date' => $data['mfg_date'] ?? $oldBatch->mfg_date,
                            'expiry_date' => $data['expiry_date'] ?? $oldBatch->expiry_date,
                            'unit_purchase_price' => $oldBatch->unit_purchase_price,
                            'mrp' => $data['mrp'] ?? $oldBatch->mrp,
                            'discount_on_purchase' => $oldBatch->discount_on_purchase,
                            'status' => 'active',
                        ]);

                    $this->applyBatchDetails($newBatch, $data);

                    $oldBatch->quantity -= $oldQty;
                    $oldBatch->available_quantity -= $oldQty;

                    if ($oldBatch->available_quantity < 0) {
                        throw new RuntimeException("Cannot move stock: old batch '{$oldBatch->batch_number}' does not have enough available quantity.");
                    }

                    $oldBatch->save();

                    $newBatch->quantity += $newQty;
                    $newBatch->available_quantity += $newQty;
                    $newBatch->save();

                    $log->inventory_batch_id = $newBatch->id;
                } else {
                    $diff = $newQty - $oldQty;
                    $oldBatch->quantity += $diff;
                    $oldBatch->available_quantity += $diff;

                    if ($oldBatch->available_quantity < 0) {
                        throw new RuntimeException('Cannot reduce quantity below what has already been consumed.');
                    }

                    $this->applyBatchDetails($oldBatch, $data);
                    $oldBatch->save();
                }

                if (filled($data['mrp'] ?? null)) {
                    $inventory->medicine->update(['mrp' => $data['mrp']]);
                }
            } elseif ($log->type === 'out') {
                $oldBatch->available_quantity -= $newQty - $oldQty;

                if ($oldBatch->available_quantity < 0) {
                    throw new RuntimeException('Cannot increase out quantity beyond what is available in the batch.');
                }

                $oldBatch->save();
            }

            $log->quantity = $newQty;
            $log->save();

            return $log;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyBatchDetails(InventoryBatch $batch, array $data): void
    {
        foreach (['mfg_date', 'expiry_date', 'mrp'] as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $batch->{$attribute} = $data[$attribute];
            }
        }
    }

    /**
     * @return Collection<int, InventoryBatch>
     */
    private function deductionBatches(Inventory $inventory, ?int $preferredBatchId, bool $includeExpired = false): Collection
    {
        $query = $inventory->batches()
            ->available()
            ->when(! $includeExpired, fn ($query) => $query->notExpired()->where('status', 'active'))
            ->lockForUpdate();

        if ($preferredBatchId) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$preferredBatchId]);
        }

        $query->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date ASC')
            ->orderBy('created_at', 'ASC');

        return $query->get();
    }

    private function log(
        InventoryBatch $batch,
        string $type,
        int $quantity,
        ?string $reason,
        ?Model $source,
    ): void {
        $batch->logs()->create([
            'type' => $type,
            'quantity' => $quantity,
            'reason' => $reason,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
        ]);
    }
}
