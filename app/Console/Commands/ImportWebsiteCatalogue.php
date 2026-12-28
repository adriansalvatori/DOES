<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Brings the website's products into this app, once. After it, this app is where they are edited and the website
 * only shows them. A product that was here already is completed in place, so its variants, prices and suppliers stay.
 */
class ImportWebsiteCatalogue extends Command
{
    protected $signature = 'catalogue:import-website {--refresh : Write the products that were already imported again, losing later edits}';

    protected $description = 'Import the products of the website (database/data/website-catalogue)';

    /** What some were called here before, by slug: the website's slug is the one that has an address. */
    private const PRODUCTS = ['business-card' => 'business-cards', 'roll-up-banner' => 'roll-up', 'postcards-one-side' => 'postcards'];

    private const CATEGORIES = ['stationary' => 'marketing-print', 'signs-banners' => 'outdoor-signage'];

    public function handle(): int
    {
        $source = database_path('data/website-catalogue');
        $data = File::json("{$source}/catalogue.json");
        $done = ['created' => 0, 'completed' => 0, 'skipped' => 0];

        DB::transaction(function () use ($data, $source, &$done): void {
            $categories = $this->categories($data['groups']);

            foreach ($data['products'] as $position => $row) {
                $product = $this->find(Product::class, $row['slug'], self::PRODUCTS) ?? new Product;

                if (filled($product->name_es) && ! $this->option('refresh')) {
                    $done['skipped']++;

                    continue;
                }

                $done[$product->exists ? 'completed' : 'created']++;
                $product->fill([
                    ...array_map(fn ($value) => $value === '' ? null : $value, Arr::except($row, ['group', 'images', 'options'])),
                    'category_id' => $categories[$row['group']],
                    'gallery' => array_map(fn (string $image): string => $this->picture("{$source}/images/{$image}"), $row['images']),
                    'sort_order' => $position + 1,
                    'is_active' => true,
                    'is_on_website' => true,
                ])->save();

                $product->options()->whereNotIn('key', array_column($row['options'], 'key'))->delete();
                foreach ($row['options'] as $order => $option) {
                    $product->options()->updateOrCreate(['key' => $option['key']], [...$option, 'position' => $order]);
                }
            }
        });

        $this->info("Products: {$done['created']} created, {$done['completed']} completed, {$done['skipped']} already here.");

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, int> Category ids by the website's slug.
     */
    private function categories(array $groups): array
    {
        $ids = [];

        foreach ($groups as $group) {
            $category = $this->find(ProductCategory::class, $group['slug'], self::CATEGORIES) ?? new ProductCategory;

            if (blank($category->name_es) || $this->option('refresh')) {
                $category->fill([
                    'slug' => $group['slug'],
                    'name' => $group['name'],
                    'name_es' => $group['name_es'],
                    'web_text' => $group['text'],
                    'web_text_es' => $group['text_es'],
                    'sort_order' => $group['position'],
                ])->save();
            }

            $ids[$group['slug']] = $category->getKey();
        }

        // The ones the website doesn't have yet go after the ones it does.
        ProductCategory::query()->whereNotIn('id', $ids)->where('sort_order', '<=', count($groups))->get()
            ->each(fn (ProductCategory $category) => $category->update(['sort_order' => count($groups) + 1]));

        return $ids;
    }

    /**
     * @template T of Product|ProductCategory
     *
     * @param  class-string<T>  $model
     * @param  array<string, string>  $before
     * @return T|null
     */
    private function find(string $model, string $slug, array $before): Product|ProductCategory|null
    {
        return $model::query()->where('slug', $slug)->first()
            ?? $model::query()->whereIn('slug', array_keys($before, $slug, true))->first();
    }

    /** Copies a picture to the public disk under a name made from its content, so running this twice adds nothing. */
    private function picture(string $file): string
    {
        $path = 'products/'.pathinfo($file, PATHINFO_FILENAME).'-'.substr((string) md5_file($file), 0, 8).'.'.pathinfo($file, PATHINFO_EXTENSION);

        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, File::get($file));
        }

        return $path;
    }
}
