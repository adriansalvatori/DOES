<?php

namespace Tests\Feature\Website;

use App\Domain\Catalogue\Models\ProductOption;
use App\Infrastructure\Website\RequestSignature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceTier;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Services\DemoEnvironmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebsiteCatalogueApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['website.secret' => 'shared']);
    }

    public function test_it_lists_what_the_website_shows_and_nothing_of_ours(): void
    {
        $supplier = Supplier::create(['name' => 'SECRET VENDOR', 'is_active' => true]);
        $product = Product::factory()->onWebsite()->create([
            'name' => 'Business cards', 'supplier_id' => $supplier->id, 'description' => 'INTERNAL NOTE', 'default_markup_percent' => 77.77,
            'website_url' => 'https://vendor.example/secret',
        ]);
        ProductOption::factory()->for($product)->create();
        $variant = ProductVariant::create(['product_id' => $product->id, 'supplier_id' => $supplier->id, 'name' => 'SECRET VARIANT', 'sku' => 'SKU-1', 'is_active' => true]);
        ProductPriceTier::create(['product_variant_id' => $variant->id, 'quantity' => 100, 'production_cost' => 12.34, 'markup_percent' => 77.77]);
        Product::factory()->onWebsite()->create(['name' => 'Hidden one', 'is_on_website' => false]);
        Product::factory()->onWebsite()->create(['name' => 'Retired one', 'is_active' => false]);
        Product::factory()->onWebsite()->create(['name' => 'Half done', 'name_es' => null]);

        $response = $this->read()->assertOk();

        $this->assertSame(['Business cards'], array_column($response->json('products'), 'name'));
        $this->assertSame([$product->category->slug], array_column($response->json('groups'), 'slug'), 'no empty groups');
        $this->assertSame('/storage/products/a.webp', $response->json('products.0.images.0'));
        $this->assertSame('sides', $response->json('products.0.options.0.key'));
        foreach (['SECRET', 'INTERNAL', '77.77', '12.34', 'vendor.example', 'SKU-1', 'cost', 'supplier', 'price'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $response->getContent());
        }
    }

    public function test_the_version_changes_only_when_something_shown_changes(): void
    {
        $product = Product::factory()->onWebsite()->create();
        $version = $this->read()->json('version');

        $product->update(['description' => 'Ours']);
        $this->assertSame($version, $this->read()->json('version'));

        $product->update(['summary' => 'New summary']);
        $this->assertNotSame($version, $this->read()->json('version'));
    }

    public function test_it_needs_the_signature(): void
    {
        $this->getJson('/api/website/catalogue')->assertUnauthorized();
    }

    public function test_renaming_a_product_or_category_keeps_its_address(): void
    {
        $product = Product::factory()->create(['name' => 'Roll-up banner']);
        $product->update(['name' => 'Retractable banner']);

        $this->assertSame('roll-up-banner', $product->fresh()->slug);
        $this->assertSame('roll-up-banner-2', Product::factory()->create(['name' => 'Roll-up banner'])->slug);
    }

    public function test_the_website_is_told_once_after_a_change_and_never_from_the_demo(): void
    {
        config(['website.url' => 'https://site.test']);
        Http::fake();
        $category = ProductCategory::factory()->create();
        $this->flushDeferred();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://site.test/api/webhooks/does'
            && RequestSignature::valid($request->header(RequestSignature::HEADER)[0], 'POST', '/api/webhooks/does', $request->body(), 'shared'));

        $category->touch();
        $category->update(['name' => 'A']);
        $category->update(['name' => 'B']);
        $this->flushDeferred();
        Http::assertSentCount(2);

        session()->put(DemoEnvironmentService::DEMO_SESSION_KEY, true);
        $category->update(['name' => 'C']);
        $this->flushDeferred();
        Http::assertSentCount(2);
    }

    private function flushDeferred(): void
    {
        app(DeferredCallbackCollection::class)->invoke();
    }

    private function read(): TestResponse
    {
        return $this->getJson('/api/website/catalogue', [RequestSignature::HEADER => RequestSignature::sign('GET', '/api/website/catalogue', '[]', 'shared')]);
    }
}
