<?php

namespace App\Application\Catalogue\Queries;

use App\Domain\Catalogue\Models\ProductOption;
use App\Models\Product;
use App\Models\ProductCategory;

/**
 * What the website shows, and nothing else. Every field is listed by hand: costs, prices, markup, suppliers,
 * vendor codes, variants and our own notes (`description`) never leave this app.
 */
class WebsiteCatalogue
{
    /**
     * @return array{version: string, groups: list<array<string, mixed>>, products: list<array<string, mixed>>}
     */
    public function __invoke(): array
    {
        $products = Product::query()->onWebsite()->with('options')->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (Product $product): bool => $product->missingForWebsite() === [])->values();
        $categories = ProductCategory::query()->whereIn('id', $products->pluck('category_id'))->orderBy('sort_order')->orderBy('name')->get();
        $slugs = $categories->pluck('slug', 'id');

        $feed = [
            'groups' => $categories->values()->map(fn (ProductCategory $category, int $position): array => [
                'id' => $category->id,
                'slug' => $category->slug,
                'name' => $category->name,
                'name_es' => (string) $category->name_es,
                'text' => (string) $category->web_text,
                'text_es' => (string) $category->web_text_es,
                'position' => $position + 1,
            ])->all(),
            'products' => $products->map(fn (Product $product, int $position): array => [
                'id' => $product->id,
                'slug' => $product->slug,
                'group' => $slugs[$product->category_id],
                'name' => $product->name,
                'name_es' => (string) $product->name_es,
                'summary' => (string) $product->summary,
                'summary_es' => (string) $product->summary_es,
                'text' => (string) $product->web_text,
                'text_es' => (string) $product->web_text_es,
                'time' => (string) $product->production_time,
                'time_es' => (string) $product->production_time_es,
                'specs' => (string) $product->web_specs,
                'specs_es' => (string) $product->web_specs_es,
                'popular' => $product->is_popular,
                'preview' => $product->preview->value ?? 'card',
                'position' => $position,
                // Paths under this app's public storage. A replaced picture gets a new name, so a path never changes content.
                'images' => array_map(fn (string $path): string => '/storage/'.$path, array_values($product->gallery ?? [])),
                'options' => $product->options->map(fn (ProductOption $option): array => [
                    'key' => $option->key,
                    'type' => $option->type->value,
                    'label' => $option->label,
                    'label_es' => (string) $option->label_es,
                    'help' => (string) $option->help,
                    'help_es' => (string) $option->help_es,
                    'choices' => $option->type->hasChoices() ? array_map(fn (array $choice): array => [
                        'value' => (string) ($choice['value'] ?? ''),
                        'label_es' => (string) ($choice['label_es'] ?? ''),
                        'color' => (string) ($choice['color'] ?? ''),
                    ], $option->choices ?? []) : [],
                    'required' => $option->is_required,
                    'when' => (string) $option->ask_when,
                ])->all(),
            ])->all(),
        ];

        return ['version' => hash('sha256', (string) json_encode($feed)), ...$feed];
    }
}
