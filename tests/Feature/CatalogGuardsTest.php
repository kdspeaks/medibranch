<?php

namespace Tests\Feature;

use App\Livewire\Pages\Medicines\MedicineCreate;
use App\Livewire\Pages\Medicines\TaxList;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\MedicineUnit;
use App\Models\Setting;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatalogGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Super Admin']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');
    }

    public function test_tax_in_use_cannot_be_deleted(): void
    {
        $tax = Tax::create(['name' => 'GST 12', 'rate' => 12, 'is_active' => true]);
        Medicine::factory()->create(['tax_id' => $tax->id]);

        Livewire::actingAs($this->admin)
            ->test(TaxList::class)
            ->callTableAction('delete', $tax);

        $this->assertNotSoftDeleted($tax);
    }

    public function test_unused_tax_can_be_deleted(): void
    {
        $tax = Tax::create(['name' => 'GST 18', 'rate' => 18, 'is_active' => true]);

        Livewire::actingAs($this->admin)
            ->test(TaxList::class)
            ->callTableAction('delete', $tax);

        $this->assertSoftDeleted($tax);
    }

    public function test_save_and_create_creates_a_second_medicine_instead_of_overwriting(): void
    {
        $manufacturer = Manufacturer::create(['name' => 'Acme Homeo', 'is_active' => true]);
        $form = MedicineForm::create(['name' => 'Dilution', 'is_active' => true]);
        $unit = MedicineUnit::create(['name' => 'Millilitre', 'short_code' => 'ml', 'is_active' => true]);
        $form->units()->attach($unit);

        $component = Livewire::actingAs($this->admin)->test(MedicineCreate::class);

        foreach (['Arnica Montana', 'Belladonna'] as $index => $name) {
            $component
                ->set('data.name', $name)
                ->set('data.barcode', 'BAR'.$index.'0000000')
                ->set('data.sku', 'SKU-TEST-'.$index)
                ->set('data.manufacturer_id', $manufacturer->id)
                ->set('data.medicine_form_id', $form->id)
                ->set('data.packing_quantity', 30)
                ->set('data.medicine_unit_id', $unit->id)
                ->set('data.mrp', 100)
                ->set('data.discount_on_purchase', 20)
                ->set('data.purchase_price', 80)
                ->set('data.discount_on_sale', 0)
                ->call('submitAndCreate')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, Medicine::count());
        $this->assertDatabaseHas('medicines', ['name' => 'Arnica Montana']);
        $this->assertDatabaseHas('medicines', ['name' => 'Belladonna']);
    }

    public function test_site_name_with_quotes_is_safely_encoded_in_alpine_data(): void
    {
        $payload = "x'}); alert(1); ({'";
        Setting::updateOrCreate(['key' => 'site_name'], ['value' => $payload]);
        cache()->forget('settings.site_name');

        $html = $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString("siteName: 'x\\u0027}); alert(1); ({\\u0027'", $html);
        $this->assertStringNotContainsString("siteName: 'x&#039;", $html);
    }
}
