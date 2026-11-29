<?php

namespace App\Imports;

use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\MedicineUnit;
use App\Models\Tax;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class MedicinesImport implements ToCollection, WithHeadingRow
{
    public $importedCount = 0;

    public $updatedCount = 0;

    public $skippedCount = 0;

    /**
     * Medicine attributes and the sheet column each one comes from. On update, an
     * attribute is only written when its column has a value in that row.
     *
     * @var array<string, string>
     */
    private const UPDATABLE_COLUMNS = [
        'name' => 'medicine_name',
        'manufacturer_id' => 'manufacturer',
        'potency' => 'potency',
        'medicine_form_id' => 'form',
        'packing_quantity' => 'packing_quantity',
        'medicine_unit_id' => 'unit',
        'purchase_price' => 'purchase_price',
        'tax_id' => 'tax_gst',
        'is_tax_inclusive' => 'is_tax_incl_in_price',
        'discount_on_purchase' => 'purchase_discount',
        'mrp' => 'mrp',
        'discount_on_sale' => 'discount_on_sale',
        'description' => 'description',
    ];

    public function collection(Collection $rows)
    {
        DB::transaction(fn () => $rows->each(fn ($row) => $this->importRow($row)));
    }

    private function importRow(Collection|array $row): void
    {
        // The heading row keys are generated from the header row in Excel (usually lowercased and snake_cased)
        // Example headers from our file: "Medicine Name", "Manufacturer", "Barcode", "Form", "Potency", "Packing Quantity", "Unit", "Stored Location", "MRP", "Purchase Discount (%)", "Purchase Price", "Tax (GST %)", "Is Tax Incl. in Price", "Discount on Sale (%)", "Description"

        if (empty($row['medicine_name']) && empty($row['barcode'])) {
            return;
        }

        // 1. Manufacturer
        $manufacturerId = null;
        if (! empty($row['manufacturer'])) {
            $manufacturer = Manufacturer::firstOrCreate(
                ['name' => trim($row['manufacturer'])],
                ['is_active' => true]
            );
            $manufacturerId = $manufacturer->id;
        }

        // 2. Form & Unit
        $formId = null;
        $unitId = null;

        if (! empty($row['form'])) {
            $form = MedicineForm::firstOrCreate(
                ['name' => trim($row['form'])],
                ['is_active' => true]
            );
            $formId = $form->id;

            if (! empty($row['unit'])) {
                $unit = MedicineUnit::firstOrCreate(
                    ['name' => trim($row['unit'])],
                    [
                        'short_code' => strtoupper(substr(trim($row['unit']), 0, 3)),
                        'is_active' => true,
                    ]
                );
                $unitId = $unit->id;

                // Sync many-to-many relationship
                if (! $form->units()->where('medicine_unit_id', $unitId)->exists()) {
                    $form->units()->attach($unitId);
                }
            }
        }

        // 3. Tax
        $taxId = null;
        if (isset($row['tax_gst'])) {
            $rate = floatval($row['tax_gst']);
            $tax = Tax::firstOrCreate(
                ['rate' => $rate],
                ['name' => 'GST '.$rate.'%', 'is_active' => true]
            );
            $taxId = $tax->id;
        }

        // Generate SKU if needed
        $sku = $this->generateSku(trim($row['medicine_name']), trim($row['potency'] ?? ''), trim($row['form'] ?? ''), $row['packing_quantity'] ?? '', trim($row['unit'] ?? ''), trim($row['manufacturer'] ?? ''));

        // Validate prices
        $mrp = floatval($row['mrp'] ?? 0);
        $discountOnPurchase = floatval($row['purchase_discount'] ?? 0);
        $purchasePrice = floatval($row['purchase_price'] ?? 0);

        // If discount is missing but prices exist
        if ($discountOnPurchase <= 0 && $mrp > 0 && $purchasePrice > 0) {
            $discountOnPurchase = (($mrp - $purchasePrice) / $mrp) * 100;
        }

        if ($purchasePrice <= 0 && $mrp > 0) {
            $purchasePrice = $mrp - ($mrp * ($discountOnPurchase / 100));
        }

        // Fallback for barcode
        $barcode = trim($row['barcode'] ?? '');
        if (empty($barcode)) {
            $barcode = 'MB'.rand(1000000000, 9999999999);
        }

        $existing = Medicine::withTrashed()->where('barcode', $barcode)->first();

        if ($existing?->trashed()) {
            $this->skippedCount++;

            return;
        }

        $medicineData = [
            'name' => trim($row['medicine_name']),
            'manufacturer_id' => $manufacturerId,
            'potency' => trim($row['potency'] ?? ''),
            'medicine_form_id' => $formId,
            'packing_quantity' => floatval($row['packing_quantity'] ?? 1),
            'medicine_unit_id' => $unitId,
            'purchase_price' => $purchasePrice,
            'tax_id' => $taxId,
            'is_tax_inclusive' => strtolower(trim($row['is_tax_incl_in_price'] ?? 'yes')) === 'yes',
            'discount_on_purchase' => round($discountOnPurchase, 2),
            'mrp' => $mrp,
            'discount_on_sale' => floatval($row['discount_on_sale'] ?? 0),
            'description' => trim($row['description'] ?? ''),
            'is_active' => true,
        ];

        if ($existing) {
            $existing->update($this->filledAttributes($row, $medicineData));
            $this->updatedCount++;

            return;
        }

        $medicineData['barcode'] = $barcode;

        $originalSku = $sku;
        $counter = 1;
        while (Medicine::withTrashed()->where('sku', $sku)->exists()) {
            $sku = $originalSku.'-'.$counter;
            $counter++;
        }

        $medicineData['sku'] = $sku;
        Medicine::create($medicineData);
        $this->importedCount++;
    }

    /**
     * @param  array<string, mixed>  $medicineData
     * @return array<string, mixed>
     */
    private function filledAttributes(Collection|array $row, array $medicineData): array
    {
        $attributes = [];

        foreach (self::UPDATABLE_COLUMNS as $attribute => $column) {
            if (filled($row[$column] ?? null)) {
                $attributes[$attribute] = $medicineData[$attribute];
            }
        }

        if (filled($row['mrp'] ?? null) && (filled($row['purchase_price'] ?? null) || filled($row['purchase_discount'] ?? null))) {
            $attributes['purchase_price'] = $medicineData['purchase_price'];
            $attributes['discount_on_purchase'] = $medicineData['discount_on_purchase'];
        }

        return $attributes;
    }

    protected function generateSku($name, $potency, $form, $qty, $unit, $brand = null)
    {
        $parts = [];
        if ($brand) {
            $parts[] = $this->generateBrandCode($brand);
        }
        if ($name) {
            $parts[] = strtoupper(Str::slug($name, '_'));
        }
        if ($potency) {
            $parts[] = strtoupper(Str::slug($potency));
        }
        if ($form) {
            $parts[] = strtoupper(substr(Str::slug($form), 0, 3));
        }
        if ($qty && $unit) {
            $parts[] = $qty.strtoupper(Str::slug($unit));
        }

        return implode('-', $parts);
    }

    protected function generateBrandCode(string $brandName): string
    {
        $cleanName = preg_replace('/[^A-Za-z0-9\s]/', '', $brandName);
        $words = array_values(array_filter(explode(' ', $cleanName)));

        if (count($words) > 1) {
            $code = '';
            foreach ($words as $word) {
                $code .= strtoupper(substr($word, 0, 1));
            }

            return substr($code, 0, 4);
        }

        return strtoupper(substr($cleanName, 0, 3));
    }
}
