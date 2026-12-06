<?php

namespace Database\Factories;

use App\Models\QuotationContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuotationContact>
 */
class QuotationContactFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'position' => 'Project Engineer',
            'phone' => '+971 5'.fake()->numerify('# ### ####'),
        ];
    }
}
