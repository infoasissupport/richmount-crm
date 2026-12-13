<?php

namespace Database\Factories;

use App\Models\LeadComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadComment>
 */
class LeadCommentFactory extends Factory
{
    /**
     * Define the model's default state. Pass the lead with ->for($lead) (there is no Lead factory).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
