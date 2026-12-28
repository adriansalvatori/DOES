<?php

namespace Database\Factories\Domain\Leads\Models;

use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadItem>
 */
class LeadItemFactory extends Factory
{
    protected $model = LeadItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'name' => 'Business cards',
            'quantity' => 500,
            'answers' => [['key' => 'quantity', 'label' => 'How many do you need?', 'value' => '500']],
        ];
    }
}
