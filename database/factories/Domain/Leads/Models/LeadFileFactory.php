<?php

namespace Database\Factories\Domain\Leads\Models;

use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadFile>
 */
class LeadFileFactory extends Factory
{
    protected $model = LeadFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['lead_id' => Lead::factory(), 'key' => '01.png', 'label' => 'Logo', 'name' => 'logo.png'];
    }

    public function arrived(): static
    {
        return $this->state(fn () => ['drive_file_id' => 'drive-'.fake()->unique()->numerify('####'), 'mime_type' => 'image/png', 'size' => 100]);
    }
}
