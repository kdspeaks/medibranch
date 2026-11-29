<?php

namespace Tests\Feature;

use App\Livewire\Pages\Medicines\Components\MedicineBatchesTable;
use App\Livewire\Pages\Medicines\Components\MedicineStocksTable;
use App\Livewire\Pages\Medicines\MedicineView;
use App\Livewire\Pages\Sales\PosTerminal;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BranchAccessTest extends TestCase
{
    use RefreshDatabase;

    private Branch $ownBranch;

    private Branch $otherBranch;

    private User $user;

    private Medicine $medicine;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'Cashier']);
        foreach (['manage-sales', 'manage-pos', 'manage-medicines'] as $permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
        }

        $this->ownBranch = Branch::factory()->create();
        $this->otherBranch = Branch::factory()->create();

        $this->user = User::factory()->create();
        $this->user->assignRole($role);
        $this->user->branches()->attach($this->ownBranch);

        $this->medicine = Medicine::factory()->create(['mrp' => 100, 'tax_id' => null]);

        $inventoryService = app(InventoryService::class);
        $inventoryService->stockIn($this->ownBranch->id, $this->medicine->id, 10, 80, 100, 20);
        $inventoryService->stockIn($this->otherBranch->id, $this->medicine->id, 10, 80, 100, 20);
    }

    public function test_pos_resets_a_tampered_branch_selection(): void
    {
        Livewire::actingAs($this->user)
            ->test(PosTerminal::class)
            ->assertSet('selectedBranchId', $this->ownBranch->id)
            ->set('selectedBranchId', $this->otherBranch->id)
            ->assertSet('selectedBranchId', $this->ownBranch->id);
    }

    public function test_pos_checkout_refuses_a_branch_the_user_is_no_longer_assigned_to(): void
    {
        $this->user->branches()->attach($this->otherBranch);

        $component = Livewire::actingAs($this->user)
            ->test(PosTerminal::class)
            ->set('selectedBranchId', $this->otherBranch->id)
            ->assertSet('selectedBranchId', $this->otherBranch->id);

        $this->user->branches()->detach($this->otherBranch);

        $component->call('processCheckout', [
            'cart' => [['medicine_id' => $this->medicine->id, 'quantity' => 1]],
        ])->assertHasErrors('cart');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_pos_refuses_an_inactive_assigned_branch(): void
    {
        $branch = Branch::factory()->create();
        $this->user->branches()->attach($branch);

        $component = Livewire::actingAs($this->user)
            ->test(PosTerminal::class)
            ->set('selectedBranchId', $branch->id);

        $branch->update(['is_active' => false]);

        $component->call('holdInvoice', [
            'cart' => [['medicine_id' => $this->medicine->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertHasErrors('cart');

        $this->assertDatabaseCount('pos_drafts', 0);
    }

    public function test_sale_view_and_receipt_are_forbidden_for_other_branches(): void
    {
        $otherSale = $this->saleAt($this->otherBranch);
        $ownSale = $this->saleAt($this->ownBranch);

        $this->actingAs($this->user)->get(route('sales.view', $otherSale))->assertForbidden();
        $this->actingAs($this->user)->get(route('sales.receipt', $otherSale))->assertForbidden();

        $this->actingAs($this->user)->get(route('sales.view', $ownSale))->assertOk();
        $this->actingAs($this->user)->get(route('sales.receipt', $ownSale))->assertOk();
    }

    public function test_medicine_view_cannot_widen_branch_scope(): void
    {
        Livewire::actingAs($this->user)
            ->test(MedicineView::class, ['medicine' => $this->medicine])
            ->set('scopedBranchId', null)
            ->assertSet('scopedBranchId', $this->ownBranch->id)
            ->set('scopedBranchId', $this->otherBranch->id)
            ->assertSet('scopedBranchId', $this->ownBranch->id);
    }

    public function test_medicine_child_tables_ignore_tampered_branch_id(): void
    {
        $ownInventory = Inventory::where('branch_id', $this->ownBranch->id)->first();
        $otherInventory = Inventory::where('branch_id', $this->otherBranch->id)->first();

        foreach ([null, $this->otherBranch->id] as $tamperedBranchId) {
            Livewire::actingAs($this->user)
                ->test(MedicineStocksTable::class, ['medicine' => $this->medicine, 'branchId' => $tamperedBranchId])
                ->loadTable()
                ->assertCanSeeTableRecords([$ownInventory])
                ->assertCanNotSeeTableRecords([$otherInventory]);

            Livewire::actingAs($this->user)
                ->test(MedicineBatchesTable::class, ['medicine' => $this->medicine, 'branchId' => $tamperedBranchId])
                ->loadTable()
                ->assertCanSeeTableRecords($ownInventory->batches)
                ->assertCanNotSeeTableRecords($otherInventory->batches);
        }
    }

    public function test_super_admin_still_sees_all_branches_in_medicine_tables(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin']);
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        Livewire::actingAs($admin)
            ->test(MedicineStocksTable::class, ['medicine' => $this->medicine, 'branchId' => null])
            ->loadTable()
            ->assertCanSeeTableRecords(Inventory::all());
    }

    private function saleAt(Branch $branch): Sale
    {
        return app(SaleService::class)->checkout(
            branchId: $branch->id,
            userId: $this->user->id,
            customerId: null,
            cartItems: [['medicine_id' => $this->medicine->id, 'quantity' => 1]],
            discount: 0,
            paymentMethod: 'cash',
            paymentStatus: 'paid',
        );
    }
}
