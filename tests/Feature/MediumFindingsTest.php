<?php

namespace Tests\Feature;

use App\Imports\MedicinesImport;
use App\Livewire\Pages\Customers\CustomerView;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Medicines\MedicineFormList;
use App\Livewire\Pages\Sales\PosTerminal;
use App\Livewire\Pages\Sales\SaleList;
use App\Livewire\Pages\Settings\SiteSettings;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryLog;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Tax;
use App\Models\User;
use App\Services\ImageOptimizerService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MediumFindingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_correcting_a_manual_stock_in_adjusts_the_batch(): void
    {
        [$branch, $medicine, $service] = $this->stock();
        $batch = $service->stockIn($branch->id, $medicine->id, 10, 80, 100, 20, 'manual');
        $log = InventoryLog::where('inventory_batch_id', $batch->id)->first();

        $service->correctManualLog($log, ['quantity' => 15, 'reason' => 'recount']);

        $this->assertSame(15, $batch->fresh()->available_quantity);
        $this->assertSame(15, $log->fresh()->quantity);
        $this->assertSame('recount', $log->fresh()->reason);
    }

    public function test_correcting_stock_in_below_consumed_quantity_is_rejected(): void
    {
        [$branch, $medicine, $service] = $this->stock();
        $batch = $service->stockIn($branch->id, $medicine->id, 10, 80, 100, 20, 'manual');
        $log = InventoryLog::where('inventory_batch_id', $batch->id)->where('type', 'in')->first();
        $service->stockOut($branch->id, $medicine->id, 8);

        try {
            $service->correctManualLog($log, ['quantity' => 5]);
            $this->fail('Reducing stock-in below what was sold must fail.');
        } catch (RuntimeException) {
        }

        $this->assertSame(2, $batch->fresh()->available_quantity);
        $this->assertSame(10, $log->fresh()->quantity);
    }

    public function test_only_manual_logs_can_be_corrected(): void
    {
        [$branch, $medicine, $service] = $this->stock();
        $customer = Customer::factory()->create();
        $batch = $service->stockIn($branch->id, $medicine->id, 10, 80, 100, 20, 'purchase', source: $customer);

        $this->expectException(RuntimeException::class);

        $service->correctManualLog(InventoryLog::where('inventory_batch_id', $batch->id)->first(), ['quantity' => 1]);
    }

    public function test_import_update_keeps_fields_whose_cells_are_blank(): void
    {
        $manufacturer = Manufacturer::create(['name' => 'Acme', 'is_active' => true]);
        $medicine = Medicine::factory()->create([
            'barcode' => 'BAR-1',
            'manufacturer_id' => $manufacturer->id,
            'mrp' => 100,
            'is_active' => false,
        ]);

        $this->import([['medicine_name' => 'Renamed', 'barcode' => 'BAR-1']]);

        $medicine->refresh();
        $this->assertSame('Renamed', $medicine->name);
        $this->assertSame($manufacturer->id, $medicine->manufacturer_id);
        $this->assertEquals(100, (float) $medicine->mrp);
        $this->assertFalse((bool) $medicine->is_active);
    }

    public function test_import_skips_soft_deleted_medicines(): void
    {
        $medicine = Medicine::factory()->create(['barcode' => 'BAR-2', 'name' => 'Old']);
        $medicine->delete();

        $import = $this->import([['medicine_name' => 'New', 'barcode' => 'BAR-2']]);

        $this->assertSame(1, $import->skippedCount);
        $this->assertSame('Old', Medicine::withTrashed()->find($medicine->id)->name);
        $this->assertSame(1, Medicine::withTrashed()->where('barcode', 'BAR-2')->count());
    }

    public function test_svg_and_fake_images_are_rejected(): void
    {
        Storage::fake('public');
        $service = app(ImageOptimizerService::class);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        try {
            $service->optimizeAndStore($svg);
            $this->fail('SVG uploads must be rejected.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $service->optimizeAndStore(UploadedFile::fake()->create('logo.png', 10, 'image/png'));
    }

    public function test_site_settings_validates_and_ignores_branch_without_permission(): void
    {
        $branch = Branch::factory()->create();
        Setting::updateOrCreate(['key' => 'site_branch_id'], ['value' => (string) $branch->id]);

        $user = $this->userWith(['manage-settings']);
        $otherBranch = Branch::factory()->create();

        Livewire::actingAs($user)
            ->test(SiteSettings::class)
            ->set('data.site_name', 'X')
            ->call('save')
            ->assertHasErrors(['data.site_name']);

        Livewire::actingAs($user)
            ->test(SiteSettings::class)
            ->set('data.site_name', 'My Pharmacy')
            ->set('data.site_branch_id', $otherBranch->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('My Pharmacy', Setting::where('key', 'site_name')->value('value'));
        $this->assertSame((string) $branch->id, Setting::where('key', 'site_branch_id')->value('value'));
    }

    public function test_sale_visibility_is_limited_to_active_assigned_branches(): void
    {
        [$user, $ownBranch, $secondBranch, $inactiveBranch, $otherBranch] = $this->multiBranchUser();
        $customer = Customer::factory()->create();

        $own = Sale::factory()->create(['branch_id' => $ownBranch->id, 'customer_id' => $customer->id, 'total_amount' => 10]);
        $second = Sale::factory()->create(['branch_id' => $secondBranch->id, 'customer_id' => $customer->id, 'total_amount' => 20]);
        $inactive = Sale::factory()->create(['branch_id' => $inactiveBranch->id, 'customer_id' => $customer->id, 'total_amount' => 40]);
        $other = Sale::factory()->create(['branch_id' => $otherBranch->id, 'customer_id' => $customer->id, 'total_amount' => 80]);

        Livewire::actingAs($user)->test(SaleList::class)->loadTable()
            ->assertCanSeeTableRecords([$own, $second])
            ->assertCanNotSeeTableRecords([$inactive, $other]);

        Livewire::actingAs($user)->test(CustomerView::class, ['customer' => $customer])->loadTable()
            ->assertCanSeeTableRecords([$own, $second])
            ->assertCanNotSeeTableRecords([$inactive, $other])
            ->assertViewHas('totalPurchases', 2)
            ->assertViewHas('totalSpent', fn ($total) => (float) $total === 30.0);
    }

    public function test_dashboard_shows_no_sales_for_user_without_active_branch(): void
    {
        Sale::factory()->create(['total_amount' => 500]);

        Livewire::actingAs(User::factory()->create())
            ->test(Dashboard::class)
            ->assertViewHas('todaySalesCount', 0)
            ->assertViewHas('todaySalesAmount', fn ($amount) => (float) $amount === 0.0);
    }

    public function test_form_in_use_cannot_be_deleted(): void
    {
        $form = MedicineForm::create(['name' => 'Dilution', 'is_active' => true]);
        Medicine::factory()->create(['medicine_form_id' => $form->id]);

        Livewire::actingAs($this->superAdmin())
            ->test(MedicineFormList::class)
            ->callTableAction('delete', $form);

        $this->assertModelExists($form);
    }

    public function test_pos_sends_zero_tax_rate_for_inactive_tax(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->userWith(['manage-pos']);
        $user->branches()->attach($branch);
        $tax = Tax::create(['name' => 'GST 12', 'rate' => 12, 'is_active' => false]);
        Medicine::factory()->create(['barcode' => 'SCAN-1', 'tax_id' => $tax->id]);

        Livewire::actingAs($user)
            ->test(PosTerminal::class)
            ->set('search', 'SCAN-1')
            ->assertDispatched('exact-match-found', fn (string $name, array $params) => (float) $params['payload']['tax_rate'] === 0.0);
    }

    /**
     * @return array{0: Branch, 1: Medicine, 2: InventoryService}
     */
    private function stock(): array
    {
        return [Branch::factory()->create(), Medicine::factory()->create(['tax_id' => null]), app(InventoryService::class)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function import(array $rows): MedicinesImport
    {
        $import = new MedicinesImport;
        $import->collection(new Collection(array_map(fn ($row) => new Collection($row), $rows)));

        return $import;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $role = Role::firstOrCreate(['name' => 'Staff-'.implode('-', $permissions)]);
        foreach ($permissions as $permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
        }

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'Super Admin']);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    /**
     * @return array{0: User, 1: Branch, 2: Branch, 3: Branch, 4: Branch}
     */
    private function multiBranchUser(): array
    {
        $user = $this->userWith(['manage-sales', 'manage-customers']);
        $ownBranch = Branch::factory()->create();
        $secondBranch = Branch::factory()->create();
        $inactiveBranch = Branch::factory()->create(['is_active' => false]);
        $otherBranch = Branch::factory()->create();
        $user->branches()->attach([$ownBranch->id, $secondBranch->id, $inactiveBranch->id]);

        return [$user, $ownBranch, $secondBranch, $inactiveBranch, $otherBranch];
    }
}
