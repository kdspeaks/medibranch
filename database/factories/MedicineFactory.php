<?php

namespace Database\Factories;

use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\Tax;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MedicineFactory extends Factory
{
    protected $model = Medicine::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word().' '.$this->faker->randomElement(['Album', 'Tincture', 'Plus', 'Mix']);
        $form = MedicineForm::inRandomOrder()->first();
        $unit = $form ? $form->units()->inRandomOrder()->first() : null;

        return [
            'name' => $name,
            'barcode' => Str::upper(Str::random(12)), // or use a fixed pattern if needed
            'sku' => strtoupper($this->faker->unique()->lexify('SKU-??????')),

            'manufacturer_id' => Manufacturer::inRandomOrder()->value('id') ?? null,
            'tax_id' => Tax::inRandomOrder()->value('id') ?? null,

            'potency' => $this->faker->randomElement(['30CH', '200CH', '1M', '10M']),
            'medicine_form_id' => $form?->id,

            'packing_quantity' => $this->faker->numberBetween(10, 100),
            'medicine_unit_id' => $unit?->id,

            'mrp' => $this->faker->randomFloat(2, 10, 600),
            'discount_on_purchase' => $this->faker->randomFloat(2, 5, 30),
            'purchase_price' => function (array $attributes) {
                return $attributes['mrp'] - ($attributes['mrp'] * ($attributes['discount_on_purchase'] / 100));
            },

            'description' => $this->faker->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
