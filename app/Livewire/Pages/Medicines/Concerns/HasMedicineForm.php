<?php

namespace App\Livewire\Pages\Medicines\Concerns;

use App\DTOs\MedicineData;
use App\Forms\Schemas\MedicineFormSchema;
use App\Models\Medicine;
use App\Services\MedicineService;
use Filament\Schemas\Schema;

trait HasMedicineForm
{
    public ?Medicine $cMedicine = null;

    public function setMedicine(Medicine $medicine): void
    {
        $this->cMedicine = $medicine;
    }

    public function computeAndSetSku(callable $get, callable $set): void
    {
        $sku = app(MedicineService::class)->generateSku(
            $get('name') ?? '',
            $get('potency') ?? null,
            (int) ($get('medicine_form_id') ?? 0),
            (int) ($get('packing_quantity') ?? 0),
            (int) ($get('medicine_unit_id') ?? 0),
            $get('manufacturer_id') ? (int) $get('manufacturer_id') : null
        );
        $set('sku', $sku);
    }

    public function saveMedicine(): Medicine
    {
        $data = MedicineData::fromArray($this->form->getState());

        $this->cMedicine = app(MedicineService::class)->save(
            $data,
            $this->cMedicine?->exists ? $this->cMedicine : null,
            auth()->id()
        );

        return $this->cMedicine;
    }

    public function medicineFormSchema(Schema $schema): Schema
    {
        return $schema->components(MedicineFormSchema::schema($this));
    }
}
