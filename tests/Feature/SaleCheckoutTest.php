<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SaleCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_creates_sale_and_deducts_inventory()
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create();
        $customer = Customer::create(['name' => 'John Doe', 'phone' => '123456']);

        $medicine = Medicine::factory()->create(['mrp' => 100, 'discount_on_purchase' => 20]);

        // Stock in 50 units
        $inventoryService = app(InventoryService::class);
        $inventoryService->stockIn(
            branchId: $branch->id,
            medicineId: $medicine->id,
            quantity: 50,
            purchasePrice: 80,
            mrp: 100,
            discountOnPurchase: 20
        );

        $saleService = app(SaleService::class);

        $cartItems = [
            [
                'medicine_id' => $medicine->id,
                'quantity' => 5,
                'unit_price' => 100,
            ],
        ];

        $sale = $saleService->checkout(
            branchId: $branch->id,
            userId: $user->id,
            customerId: $customer->id,
            cartItems: $cartItems,
            discount: 50,
            paymentMethod: 'cash',
            paymentStatus: 'paid'
        );

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'branch_id' => $branch->id,
            'total_amount' => 450, // 5 * 100 = 500 - 50 discount
        ]);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
        ]);

        // Check inventory deduction
        $inventory = Inventory::where('branch_id', $branch->id)->where('medicine_id', $medicine->id)->first();
        $this->assertEquals(45, $inventory->quantity);
        $this->assertEquals(45, $inventory->batches()->first()->available_quantity);
    }

    public function test_checkout_ignores_client_unit_price_and_uses_batch_mrp(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine(mrp: 100);

        $sale = $this->checkout($branch, $user, [
            ['medicine_id' => $medicine->id, 'quantity' => 2, 'unit_price' => 0.01],
        ]);

        $this->assertEquals(200, (float) $sale->total_amount);
        $this->assertEquals(100, (float) $sale->items->first()->unit_price);
    }

    public function test_checkout_records_the_batch_actually_deducted(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine(mrp: 100);
        $realBatchId = Inventory::where('medicine_id', $medicine->id)->first()->batches()->value('id');

        $sale = $this->checkout($branch, $user, [
            ['medicine_id' => $medicine->id, 'quantity' => 1, 'inventory_batch_id' => 999999],
        ]);

        $this->assertSame($realBatchId, $sale->items->first()->inventory_batch_id);
    }

    public function test_checkout_rejects_non_positive_quantities(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine();

        foreach ([0, -5, 'abc', 1.5] as $quantity) {
            try {
                $this->checkout($branch, $user, [['medicine_id' => $medicine->id, 'quantity' => $quantity]]);
                $this->fail("Quantity {$quantity} should be rejected.");
            } catch (RuntimeException) {
                $this->assertDatabaseCount('sales', 0);
            }
        }

        $this->assertEquals(50, Inventory::where('medicine_id', $medicine->id)->first()->quantity);
    }

    public function test_checkout_rejects_negative_discount(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine();

        $this->expectException(RuntimeException::class);

        $this->checkout($branch, $user, [['medicine_id' => $medicine->id, 'quantity' => 1]], discount: -10);
    }

    public function test_checkout_rejects_discount_larger_than_bill_and_rolls_back_stock(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine(mrp: 100);

        try {
            $this->checkout($branch, $user, [['medicine_id' => $medicine->id, 'quantity' => 1]], discount: 150);
            $this->fail('Discount above the bill total should be rejected.');
        } catch (RuntimeException) {
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(50, Inventory::where('medicine_id', $medicine->id)->first()->quantity);
    }

    public function test_checkout_rejects_inactive_medicine(): void
    {
        [$branch, $user, $medicine] = $this->stockedMedicine();
        $medicine->update(['is_active' => false]);

        $this->expectException(RuntimeException::class);

        $this->checkout($branch, $user, [['medicine_id' => $medicine->id, 'quantity' => 1]]);
    }

    public function test_checkout_throws_cleanly_when_medicine_not_stocked_in_branch(): void
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create();
        $medicine = Medicine::factory()->create(['tax_id' => null]);

        $this->expectException(RuntimeException::class);

        $this->checkout($branch, $user, [['medicine_id' => $medicine->id, 'quantity' => 1]]);
    }

    /**
     * @return array{0: Branch, 1: User, 2: Medicine}
     */
    private function stockedMedicine(float $mrp = 100): array
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create();
        $medicine = Medicine::factory()->create(['mrp' => $mrp, 'tax_id' => null]);

        app(InventoryService::class)->stockIn($branch->id, $medicine->id, 50, $mrp * 0.8, $mrp, 20);

        return [$branch, $user, $medicine];
    }

    private function checkout(Branch $branch, User $user, array $cart, float $discount = 0): Sale
    {
        return app(SaleService::class)->checkout(
            branchId: $branch->id,
            userId: $user->id,
            customerId: null,
            cartItems: $cart,
            discount: $discount,
            paymentMethod: 'cash',
            paymentStatus: 'paid',
        );
    }
}
