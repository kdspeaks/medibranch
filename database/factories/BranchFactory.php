<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Sanjibani Branch',
            'code' => strtoupper($this->faker->unique()->lexify('???-??')),
            'address' => $this->faker->address,
            'gst_number' => 'GST'.$this->faker->numerify('##########'),
            'phone' => $this->faker->optional()->phoneNumber,
            'email' => $this->faker->optional()->safeEmail(),
            'is_active' => true, // 90% active
        ];
    }
}
