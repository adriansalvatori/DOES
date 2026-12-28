<?php

namespace App\Models;

use App\Domain\Catalogue\Enums\LogoPreview;
use App\Domain\Catalogue\Models\ProductOption;
use App\Support\TokenSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'supplier_id',
        'name',
        'description',
        'image_url',
        'possible_sizes',
        'website_url',
        'mockup_url',
        'template_url',
        'default_markup_percent',
        'sort_order',
        'is_active',
        'slug',
        'name_es',
        'summary',
        'summary_es',
        'web_text',
        'web_text_es',
        'production_time',
        'production_time_es',
        'web_specs',
        'web_specs_es',
        'gallery',
        'preview',
        'is_popular',
        'is_on_website',
    ];

    protected $casts = [
        'possible_sizes' => 'array',
        'default_markup_percent' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'gallery' => 'array',
        'preview' => LogoPreview::class,
        'is_popular' => 'boolean',
        'is_on_website' => 'boolean',
    ];

    /**
     * The slug is the product's address on the website: made from the first name and kept when the name changes.
     */
    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            $product->slug = self::freeSlug($product->slug ?: (string) $product->name);
        });
    }

    public static function freeSlug(string $text): string
    {
        $base = Str::slug($text) ?: 'product';
        $slug = $base;
        for ($n = 2; self::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id')->orderBy('sort_order')->orderBy('name');
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position')->orderBy('id');
    }

    /**
     * What it still needs before the website can show it: a photo, a category and both languages.
     *
     * @return list<string>
     */
    public function missingForWebsite(): array
    {
        return array_values(array_filter([
            $this->category_id === null ? __('Category') : null,
            ($this->gallery ?? []) === [] ? __('Photo') : null,
            blank($this->name_es) ? __('Name in Spanish') : null,
            blank($this->summary) ? __('Summary in English') : null,
            blank($this->summary_es) ? __('Summary in Spanish') : null,
        ]));
    }

    /** What the website shows: active products marked for it that have everything they need. */
    public function scopeOnWebsite(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_on_website', true)->whereNotNull('category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return TokenSearch::apply(
            $query,
            $search,
            fn (Builder $q, string $term) => $q
                ->where('name', 'like', $term)
                ->orWhere('description', 'like', $term)
                ->orWhereHas('category', fn (Builder $cq) => $cq->where('name', 'like', $term))
                ->orWhereHas('variants', fn (Builder $vq) => $vq->where('name', 'like', $term)),
        );
    }

    /**
     * Get sizes as an array of strings.
     */
    public function getSizesList(): array
    {
        if (is_array($this->possible_sizes)) {
            return $this->possible_sizes;
        }

        if (empty($this->possible_sizes)) {
            return [];
        }

        return array_map('trim', explode(',', (string) $this->possible_sizes));
    }
}
