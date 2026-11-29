<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\InventoryLog;
use App\Models\Medicine;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SaleService
{
    public function __construct(
        protected PricingService $pricingService,
        protected InventoryService $inventoryService
    ) {}

    /**
     * Prices are always taken from the batch actually deducted (falling back to the
     * medicine MRP); any client-supplied `unit_price` is ignored.
     *
     * @param  array<int, array{medicine_id: int|string, quantity: int|string, inventory_batch_id?: int|string|null}>  $cartItems
     *
     * @throws RuntimeException when the cart, discount or stock is invalid
     */
    public function checkout(
        int $branchId,
        int $userId,
        ?int $customerId,
        array $cartItems,
        float $discount,
        string $paymentMethod,
        string $paymentStatus,
        ?string $paymentReference = null,
        bool $applyRoundOff = false,
        ?string $notes = null
    ): Sale {
        $cartItems = $this->normalizeCart($cartItems);

        if ($discount < 0) {
            throw new RuntimeException(__('messages.invalid_discount'));
        }

        return DB::transaction(function () use (
            $branchId,
            $userId,
            $customerId,
            $cartItems,
            $discount,
            $paymentMethod,
            $paymentStatus,
            $paymentReference,
            $applyRoundOff,
            $notes
        ) {
            $branch = Branch::findOrFail($branchId);
            $branchCode = strtoupper(Str::slug($branch->code ?? $branch->name));

            $subTotal = 0;
            $taxAmount = 0;

            $sale = Sale::create([
                'branch_id' => $branchId,
                'user_id' => $userId,
                'customer_id' => $customerId,
                'invoice_number' => 'TMP-'.Str::uuid(),
                'sale_date' => now(),
                'sub_total' => 0,
                'discount' => $discount,
                'tax_amount' => 0,
                'round_off' => 0,
                'total_amount' => 0,
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference,
                'payment_status' => $paymentStatus,
                'status' => 'completed',
                'notes' => $notes,
            ]);

            $invoiceNumber = 'INV-'.$branchCode.'-'.$sale->id;
            $sale->update(['invoice_number' => $invoiceNumber]);

            foreach ($cartItems as $item) {
                $medicine = Medicine::findOrFail($item['medicine_id']);

                if (! $medicine->is_active) {
                    throw new RuntimeException(__('messages.medicine_inactive', ['name' => $medicine->name]));
                }

                $reason = "Sale #{$invoiceNumber}";

                $inventory = $this->inventoryService->stockOut(
                    branchId: $branchId,
                    medicineId: $medicine->id,
                    quantity: $item['quantity'],
                    reason: $reason,
                    preferredBatchId: $item['inventory_batch_id'],
                    source: $sale,
                );

                $deductionLogs = InventoryLog::query()
                    ->with('batch')
                    ->where('source_type', $sale->getMorphClass())
                    ->where('source_id', $sale->id)
                    ->where('reason', $reason)
                    ->where('type', 'out')
                    ->whereIn('inventory_batch_id', $inventory->batches()->select('id'))
                    ->orderBy('id')
                    ->get();

                $primaryBatch = $deductionLogs->first()?->batch;
                $unitPrice = (float) ($primaryBatch?->mrp ?: $medicine->mrp);

                $pricing = $this->pricingService->lineWithTax(
                    $item['quantity'],
                    $unitPrice,
                    $branch->taxable ? $medicine->tax_id : null,
                    $branch->taxable ? (bool) $medicine->is_tax_inclusive : false
                );

                $saleItem = $sale->items()->create([
                    'medicine_id' => $medicine->id,
                    'inventory_batch_id' => $primaryBatch?->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                    'margin' => 0,
                    'tax_amount' => $pricing['tax_amount'],
                    'sub_total' => $pricing['line_sub_total'],
                    'total_amount' => $pricing['line_total_amount'],
                ]);

                InventoryLog::whereKey($deductionLogs->modelKeys())->update([
                    'source_type' => $saleItem->getMorphClass(),
                    'source_id' => $saleItem->id,
                ]);

                $subTotal += $pricing['line_sub_total'];
                $taxAmount += $pricing['tax_amount'];
            }

            $grossTotal = $subTotal + $taxAmount;

            if ($discount > $grossTotal) {
                throw new RuntimeException(__('messages.invalid_discount'));
            }

            $rawTotal = $grossTotal - $discount;
            $roundOff = 0;
            $totalAmount = $rawTotal;

            if ($applyRoundOff) {
                $totalAmount = round($rawTotal);
                $roundOff = $totalAmount - $rawTotal;
            }

            $sale->update([
                'sub_total' => $subTotal,
                'tax_amount' => $taxAmount,
                'round_off' => $roundOff,
                'total_amount' => $totalAmount,
            ]);

            return $sale->fresh(['items.medicine', 'customer']);
        });
    }

    /**
     * @param  array<int, mixed>  $cartItems
     * @return array<int, array{medicine_id: int, quantity: int, inventory_batch_id: ?int}>
     */
    private function normalizeCart(array $cartItems): array
    {
        if ($cartItems === []) {
            throw new RuntimeException('Cart is empty.');
        }

        return array_map(function (mixed $item): array {
            if (! is_array($item)) {
                throw new RuntimeException(__('messages.invalid_cart_quantity'));
            }

            $medicineId = filter_var($item['medicine_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            $batchId = filter_var($item['inventory_batch_id'] ?? null, FILTER_VALIDATE_INT);

            if ($medicineId === false || $quantity === false || $quantity < 1) {
                throw new RuntimeException(__('messages.invalid_cart_quantity'));
            }

            return [
                'medicine_id' => $medicineId,
                'quantity' => $quantity,
                'inventory_batch_id' => $batchId === false ? null : $batchId,
            ];
        }, array_values($cartItems));
    }
}
