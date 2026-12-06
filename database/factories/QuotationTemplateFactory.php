<?php

namespace Database\Factories;

use App\Models\QuotationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuotationTemplate>
 */
class QuotationTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'terms',
            'name' => fake()->unique()->words(3, true),
            'body' => '1. '.fake()->sentence()."\n2. ".fake()->sentence(),
        ];
    }

    /**
     * A Payment Terms template.
     */
    public function payment(): static
    {
        return $this->state(fn () => ['kind' => 'payment']);
    }
}
