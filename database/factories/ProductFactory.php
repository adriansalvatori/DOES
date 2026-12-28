<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['category_id' => ProductCategory::factory(), 'name' => ucfirst(fake()->unique()->words(2, true)), 'is_active' => true];
    }

    /** Everything the website needs, and shown there. */
    public function onWebsite(): static
    {
        return $this->state(fn () => [
            'name_es' => 'Producto',
            'summary' => 'A short summary.',
            'summary_es' => 'Un resumen corto.',
            'gallery' => ['products/a.webp'],
            'preview' => 'card',
            'is_on_website' => true,
        ]);
    }
}
