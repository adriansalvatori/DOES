<?php

namespace Database\Factories\Domain\Catalogue\Models;

use App\Domain\Catalogue\Models\ProductOption;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductOption>
 */
class ProductOptionFactory extends Factory
{
    protected $model = ProductOption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'key' => 'sides',
            'type' => 'choice',
            'label' => 'One side or two?',
            'label_es' => '¿Un lado o dos?',
            'choices' => [['value' => 'One side', 'label_es' => 'Un lado', 'color' => '']],
        ];
    }
}
