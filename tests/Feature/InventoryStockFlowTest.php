<?php

namespace Tests\Feature;

use App\DTOs\PurchaseData;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Tax;
use App\Services\InventoryService;
use App\Services\PricingService;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class InventoryStockFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_out_skips_expired_batches(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $expired = $service->stockIn($branch->id, $medicine->id, 20, 80, 100, 20, expiryDate: now()->subMonth()->toDateString());
        $fresh = $service->stockIn($branch->id, $medicine->id, 50, 80, 100, 20, expiryDate: now()->addYear()->toDateString());

        $service->stockOut($branch->id, $medicine->id, 10);

        $this->assertSame(20, $expired->fresh()->available_quantity);
        $this->assertSame(40, $fresh->fresh()->available_quantity);
    }

    public function test_stock_out_skips_quarantined_batches(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $quarantined = $service->stockIn($branch->id, $medicine->id, 20, 80, 100, 20, batchNumber: 'Q1');
        $quarantined->update(['status' => 'quarantined']);
        $active = $service->stockIn($branch->id, $medicine->id, 20, 80, 100, 20, batchNumber: 'A1');

        $service->stockOut($branch->id, $medicine->id, 5);

        $this->assertSame(20, $quarantined->fresh()->available_quantity);
        $this->assertSame(15, $active->fresh()->available_quantity);
    }

    public function test_expired_stock_does_not_count_towards_availability(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $service->stockIn($branch->id, $medicine->id, 20, 80, 100, 20, expiryDate: now()->subDay()->toDateString());
        $service->stockIn($branch->id, $medicine->id, 5, 80, 100, 20, expiryDate: now()->addYear()->toDateString());

        $this->expectException(RuntimeException::class);

        $service->stockOut($branch->id, $medicine->id, 10);
    }

    public function test_manual_write_off_can_remove_expired_stock(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $expired = $service->stockIn($branch->id, $medicine->id, 20, 80, 100, 20, expiryDate: now()->subDay()->toDateString());

        $service->stockOut($branch->id, $medicine->id, 20, 'expired_write_off', includeExpired: true);

        $this->assertSame(0, $expired->fresh()->available_quantity);
    }

    public function test_stock_out_without_inventory_row_throws(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $this->expectException(RuntimeException::class);

        $service->stockOut($branch->id, $medicine->id, 1);
    }

    public function test_stock_in_with_different_expiry_creates_a_new_batch(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $first = $service->stockIn($branch->id, $medicine->id, 100, 80, 100, 20, expiryDate: '2026-12-31');
        $second = $service->stockIn($branch->id, $medicine->id, 50, 80, 100, 20, expiryDate: '2028-06-30');

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('2026-12-31', $first->fresh()->expiry_date->toDateString());
        $this->assertSame(100, $first->fresh()->available_quantity);
    }

    public function test_stock_in_with_identical_batch_details_merges(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $first = $service->stockIn($branch->id, $medicine->id, 10, 80, 100, 20, batchNumber: 'B1', expiryDate: '2027-01-31');
        $second = $service->stockIn($branch->id, $medicine->id, 5, 80, 100, 20, batchNumber: 'B1', expiryDate: '2027-01-31');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(15, $second->available_quantity);
    }

    public function test_stock_in_never_reactivates_a_quarantined_batch(): void
    {
        [$branch, $medicine, $service] = $this->setUpStock();

        $quarantined = $service->stockIn($branch->id, $medicine->id, 10, 80, 100, 20, batchNumber: 'B1');
        $quarantined->update(['status' => 'quarantined']);

        $new = $service->stockIn($branch->id, $medicine->id, 5, 80, 100, 20, batchNumber: 'B1');

        $this->assertNotSame($quarantined->id, $new->id);
        $this->assertSame('quarantined', $quarantined->fresh()->status);
        $this->assertSame(10, $quarantined->fresh()->available_quantity);
    }

    public function test_purchase_total_amount_includes_line_totals_and_tax(): void
    {
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create(['tax_id' => null]);
        $tax = Tax::create(['name' => 'GST 5', 'rate' => 5, 'is_active' => true]);

        $purchase = app(PurchaseService::class)->save(PurchaseData::fromArray([
            'branch_id' => $branch->id,
            'purchase_date' => now()->toDateString(),
            'status' => 'draft',
            'ref_code_prefix' => 'PUR-',
            'ref_code_count' => 1,
            'items' => [
                ['medicine_id' => $medicine->id, 'quantity' => 10, 'unit_purchase_price' => 50, 'mrp' => 60, 'tax_id' => $tax->id],
                ['medicine_id' => $medicine->id, 'quantity' => 2, 'unit_purchase_price' => 25, 'mrp' => 30],
            ],
        ]));

        $this->assertEquals(575.00, (float) $purchase->total_amount);
    }

    public function test_inactive_tax_is_not_charged(): void
    {
        $tax = Tax::create(['name' => 'GST 12', 'rate' => 12, 'is_active' => false]);

        $line = app(PricingService::class)->lineWithTax(1, 100, $tax->id);

        $this->assertEquals(0.0, $line['tax_amount']);
        $this->assertEquals(100.0, $line['line_total_amount']);
    }

    /**
     * @return array{0: Branch, 1: Medicine, 2: InventoryService}
     */
    private function setUpStock(): array
    {
        return [
            Branch::factory()->create(),
            Medicine::factory()->create(['tax_id' => null]),
            app(InventoryService::class),
        ];
    }
}
