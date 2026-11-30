<?php

namespace Tests\Feature;

use App\DTOs\PurchaseData;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchaseFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_draft_copy_cannot_receive_an_already_received_purchase(): void
    {
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create(['tax_id' => null]);
        $service = app(PurchaseService::class);

        $purchase = $service->save($this->purchaseData($branch, $medicine, 'draft'));
        $staleCopy = Purchase::find($purchase->id);

        $service->save($this->purchaseData($branch, $medicine, 'received'), $purchase);

        try {
            $service->save($this->purchaseData($branch, $medicine, 'received'), $staleCopy);
            $this->fail('A stale copy must not receive the purchase a second time.');
        } catch (ValidationException) {
        }

        $this->assertSame(10, (int) $medicine->inventories()->first()->quantity);
    }

    public function test_next_ref_code_count_compares_numerically(): void
    {
        foreach ([1, 2, 9, 10, 11] as $count) {
            Purchase::factory()->create(['ref_code_count' => (string) $count]);
        }

        $this->assertSame(12, Purchase::nextRefCodeCount());
    }

    public function test_next_ref_code_count_never_reuses_deleted_numbers(): void
    {
        Purchase::factory()->create(['ref_code_count' => '5', 'status' => 'draft'])->delete();

        $this->assertSame(6, Purchase::nextRefCodeCount());
    }

    public function test_deleting_a_purchase_is_soft_and_keeps_its_items(): void
    {
        $purchase = app(PurchaseService::class)->save(
            $this->purchaseData(Branch::factory()->create(), Medicine::factory()->create(['tax_id' => null]), 'draft')
        );

        $purchase->delete();

        $this->assertSoftDeleted($purchase);
        $this->assertDatabaseHas('purchase_items', ['purchase_id' => $purchase->id]);
    }

    public function test_deleting_a_supplier_is_soft_and_purchase_history_keeps_it(): void
    {
        $purchase = Purchase::factory()->create();
        $supplier = $purchase->supplier;

        $supplier->delete();

        $this->assertSoftDeleted($supplier);
        $this->assertSame($supplier->id, $purchase->fresh()->supplier_id);
        $this->assertSame($supplier->name, $purchase->fresh()->supplier?->name);
    }

    private function purchaseData(Branch $branch, Medicine $medicine, string $status): PurchaseData
    {
        return PurchaseData::fromArray([
            'branch_id' => $branch->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'purchase_date' => now()->toDateString(),
            'status' => $status,
            'ref_code_prefix' => 'PO/',
            'ref_code_count' => 1,
            'items' => [
                ['medicine_id' => $medicine->id, 'quantity' => 10, 'unit_purchase_price' => 80, 'mrp' => 100],
            ],
        ]);
    }
}
