<?php

namespace Database\Factories\Domain\Leads\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => fake()->uuid(),
            'name' => fake()->name(),
            'phone' => '(305) 555-'.fake()->unique()->numerify('####'),
            'email' => fake()->unique()->safeEmail(),
            'language' => 'en',
            'submitted_at' => now(),
        ];
    }
}
