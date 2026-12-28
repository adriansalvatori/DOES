<?php

namespace Tests\Feature\Catalogue;

use App\Domain\Catalogue\Models\ProductOption;
use App\Livewire\Catalogue\CataloguePage;
use App\Livewire\Catalogue\ProductEditor;
use App\Livewire\Pricing\PricingIndex;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogueScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_people_who_manage_prices_edit_it(): void
    {
        $product = Product::factory()->onWebsite()->create();

        $this->actingAs(User::factory()->sales()->create());
        $this->get('/catalogue')->assertForbidden();
        $this->get("/catalogue/{$product->id}")->assertForbidden();
        $this->actingAs(User::factory()->coordinator()->create());
        $this->get('/catalogue')->assertOk()->assertSee($product->name);
        $this->get('/catalogue/new')->assertOk();
        $this->get("/catalogue/{$product->id}")->assertOk()->assertSee($product->slug);
    }

    public function test_a_new_product_with_pictures_and_options_goes_on_the_website(): void
    {
        Storage::fake('public');
        $category = ProductCategory::factory()->create();

        $page = Livewire::actingAs(User::factory()->create())->test(ProductEditor::class)
            ->set('text.name', 'Car magnets')->set('categoryId', $category->id)->set('isOnWebsite', true)
            ->call('save')->assertHasErrors('isOnWebsite');
        $this->assertSame(0, Product::count());

        $page->set('text.name_es', 'Imanes para carro')->set('text.summary', 'On and off.')->set('text.summary_es', 'Quita y pon.')
            ->set('pictures', [UploadedFile::fake()->image('a.png', 50, 50)])
            ->call('addOption')->set('options.0.label', 'One side or two?')->set('options.0.choices.0.value', 'One side')
            ->call('addChoice', 0)
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame('car-magnets', $product->slug);
        $this->assertTrue($product->is_on_website);
        Storage::disk('public')->assertExists($product->gallery[0]);
        $this->assertSame('one_side_or_two', $product->options->sole()->key);
        $this->assertCount(1, $product->options->sole()->choices);
    }

    public function test_editing_keeps_option_keys_and_everything_pricing_owns(): void
    {
        $product = Product::factory()->onWebsite()->create(['description' => 'Ours', 'possible_sizes' => ['2x3']]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Matte', 'is_active' => true]);
        ProductOption::factory()->for($product)->create();
        ProductOption::factory()->for($product)->create(['key' => 'gone', 'position' => 1]);

        Livewire::actingAs(User::factory()->create())->test(ProductEditor::class, ['product' => $product])
            ->set('options.0.label', 'Sides?')->call('removeOption', 1)->set('text.name', 'Renamed')->call('save')->assertHasNoErrors()->assertSet('saved', true);

        $product->refresh();
        $this->assertSame(['sides' => 'Sides?'], $product->options->pluck('label', 'key')->all());
        $this->assertSame(['Ours', ['2x3'], 'Renamed'], [$product->description, $product->possible_sizes, $product->name]);
        $this->assertTrue($variant->exists());
    }

    public function test_the_list_hides_and_shows_a_product_and_edits_a_category(): void
    {
        $ready = Product::factory()->onWebsite()->create();
        $unready = Product::factory()->create();
        $page = Livewire::actingAs(User::factory()->create())->test(CataloguePage::class);

        $page->call('toggleWebsite', $ready->id);
        $this->assertFalse($ready->fresh()->is_on_website);
        $page->call('toggleWebsite', $unready->id)->assertRedirect(route('catalogue.edit', ['product' => $unready->id]));
        $this->assertFalse($unready->fresh()->is_on_website);

        $slug = $ready->category->slug;
        $page->call('editCategory', $ready->category_id)->set('category.name', 'New name')->call('saveCategory')->assertHasNoErrors();
        $this->assertSame(['New name', $slug], [$ready->category->fresh()->name, $ready->category->fresh()->slug]);
    }

    public function test_pricing_shows_products_without_variants(): void
    {
        Product::factory()->create(['name' => 'Bare product']);

        Livewire::actingAs(User::factory()->create())->test(PricingIndex::class)->assertOk()->assertSee('Bare product');
    }

    public function test_the_import_completes_what_we_had_and_runs_twice_safely(): void
    {
        Storage::fake('public');
        $category = ProductCategory::create(['name' => 'Stationary', 'sort_order' => 1]);
        $apparel = ProductCategory::create(['name' => 'Apparel', 'sort_order' => 4]);
        $card = Product::create(['name' => 'Business Card', 'category_id' => $category->id, 'description' => 'Ours']);
        ProductVariant::create(['product_id' => $card->id, 'name' => 'Matte']);

        $this->artisan('catalogue:import-website')->assertSuccessful();
        $card->refresh();
        $this->assertSame(['business-cards', 'Ours', 'marketing-print'], [$card->slug, $card->description, $category->fresh()->slug]);
        $this->assertCount(1, $card->variants);
        $this->assertSame(18, Product::query()->onWebsite()->get()->filter(fn (Product $product): bool => $product->missingForWebsite() === [])->count());
        $this->assertSame(5, $apparel->fresh()->sort_order);

        $card->update(['summary' => 'Edited here']);
        $files = count(Storage::disk('public')->allFiles());
        $this->artisan('catalogue:import-website')->assertSuccessful();
        $this->assertSame([18, 'Edited here', $files], [Product::count(), $card->fresh()->summary, count(Storage::disk('public')->allFiles())]);
    }
}
