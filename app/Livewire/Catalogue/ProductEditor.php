<?php

namespace App\Livewire\Catalogue;

use App\Domain\Catalogue\Enums\LogoPreview;
use App\Domain\Catalogue\Enums\OptionType;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A product as the website shows it: names and text in both languages, pictures, and the options the quote form
 * asks about. Its variants, costs and suppliers are edited in Pricing.
 */
class ProductEditor extends Component
{
    use WithFileUploads;

    private const TEXT = [
        'name', 'name_es', 'summary', 'summary_es', 'web_text', 'web_text_es', 'production_time', 'production_time_es',
        'web_specs', 'web_specs_es',
    ];

    #[Locked]
    public ?int $productId = null;

    /** @var array<string, string> */
    public array $text = [];

    public ?int $categoryId = null;

    public string $preview = 'card';

    public int|string $sortOrder = 0;

    public bool $isPopular = false;

    public bool $isOnWebsite = false;

    /** @var list<string> Paths on the public disk. The first one is the main picture. */
    #[Locked]
    public array $gallery = [];

    /** @var array<int, mixed> */
    public array $pictures = [];

    /** @var list<array<string, mixed>> */
    public array $options = [];

    public bool $saved = false;

    public function mount(?Product $product = null): void
    {
        $this->authorizeAccess();
        $product = $product?->exists ? $product : new Product(['sort_order' => (int) Product::max('sort_order') + 1]);

        $this->productId = $product->getKey();
        foreach (self::TEXT as $field) {
            $this->text[$field] = (string) $product->{$field};
        }
        $this->categoryId = $product->category_id;
        $this->preview = $product->preview->value ?? LogoPreview::CARD->value;
        $this->sortOrder = (int) $product->sort_order;
        $this->isPopular = (bool) $product->is_popular;
        $this->isOnWebsite = (bool) $product->is_on_website;
        $this->gallery = array_values($product->gallery ?? []);
        $this->options = $product->exists ? $product->options->map(fn ($option): array => [
            'key' => $option->key,
            'type' => $option->type->value,
            'label' => $option->label,
            'label_es' => (string) $option->label_es,
            'help' => (string) $option->help,
            'help_es' => (string) $option->help_es,
            'choices' => array_values($option->choices ?? []),
            'is_required' => $option->is_required,
            'ask_when' => (string) $option->ask_when,
        ])->all() : [];
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->saved = false;
    }

    public function updatedPictures(): void
    {
        $this->validate(['pictures' => ['array', 'max:12'], 'pictures.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192']], [
            'pictures.*' => __('Use JPG, PNG or WebP pictures of up to 8 MB.'),
        ]);

        foreach ($this->pictures as $picture) {
            $this->gallery[] = $picture->store('products', 'public');
        }
        $this->pictures = [];
    }

    public function removePicture(int $index): void
    {
        unset($this->gallery[$index]);
        $this->gallery = array_values($this->gallery);
        $this->saved = false;
    }

    public function makeMain(int $index): void
    {
        if (isset($this->gallery[$index])) {
            $path = $this->gallery[$index];
            unset($this->gallery[$index]);
            $this->gallery = [$path, ...array_values($this->gallery)];
            $this->saved = false;
        }
    }

    public function addOption(): void
    {
        $this->options[] = ['key' => '', 'type' => 'choice', 'label' => '', 'label_es' => '', 'help' => '', 'help_es' => '', 'choices' => [$this->blankChoice()], 'is_required' => false, 'ask_when' => ''];
        $this->saved = false;
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
        $this->saved = false;
    }

    public function moveOptionUp(int $index): void
    {
        if ($index > 0 && isset($this->options[$index])) {
            [$this->options[$index - 1], $this->options[$index]] = [$this->options[$index], $this->options[$index - 1]];
            $this->saved = false;
        }
    }

    public function addChoice(int $option): void
    {
        if (isset($this->options[$option])) {
            $this->options[$option]['choices'][] = $this->blankChoice();
        }
    }

    public function removeChoice(int $option, int $choice): void
    {
        unset($this->options[$option]['choices'][$choice]);
        $this->options[$option]['choices'] = array_values($this->options[$option]['choices'] ?? []);
        $this->saved = false;
    }

    public function save(): void
    {
        $this->validate([
            'text.name' => ['required', 'string', 'max:255'],
            'text.name_es' => ['nullable', 'string', 'max:255'],
            'text.summary' => ['nullable', 'string', 'max:300'],
            'text.summary_es' => ['nullable', 'string', 'max:300'],
            'text.*' => ['nullable', 'string', 'max:5000'],
            'categoryId' => ['required', 'exists:product_categories,id'],
            'preview' => [Rule::enum(LogoPreview::class)],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:9999'],
            'options' => ['array', 'max:20'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.type' => [Rule::enum(OptionType::class)],
            'options.*.ask_when' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9_-]+\s*!?=\s*.+$/i'],
            'options.*.choices.*.value' => ['nullable', 'string', 'max:255', 'not_regex:/[|\r\n]/'],
            'options.*.choices.*.label_es' => ['nullable', 'string', 'max:255', 'not_regex:/[|\r\n]/'],
            'options.*.choices.*.color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
        ]);

        $options = $this->cleanOptions();

        $product = DB::transaction(function () use ($options): Product {
            $product = Product::query()->findOrNew($this->productId);
            $product->fill([
                ...array_map(fn (string $value): ?string => trim($value) ?: null, array_intersect_key($this->text, array_flip(self::TEXT))),
                'category_id' => $this->categoryId,
                'preview' => $this->preview,
                'sort_order' => (int) $this->sortOrder,
                'is_popular' => $this->isPopular,
                'is_on_website' => $this->isOnWebsite,
                'gallery' => $this->gallery,
            ]);
            if (! $product->exists) {
                $product->is_active = true;
            }

            if ($this->isOnWebsite && ($missing = $product->missingForWebsite()) !== []) {
                throw ValidationException::withMessages(['isOnWebsite' => __('To show it on the website, add: :fields.', ['fields' => implode(', ', $missing)])]);
            }

            $product->save();
            $product->options()->whereNotIn('key', array_column($options, 'key'))->get()->each->delete();
            foreach ($options as $option) {
                $product->options()->updateOrCreate(['key' => $option['key']], $option);
            }

            return $product;
        });

        if ($this->productId === null) {
            $this->redirectRoute('catalogue.edit', ['product' => $product->getKey()], navigate: true);

            return;
        }

        $this->mount($product->fresh());
        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.catalogue.product-editor', [
            'categories' => ProductCategory::query()->orderBy('sort_order')->get(['id', 'name']),
            'product' => $this->productId === null ? null : Product::query()->withCount('variants')->find($this->productId),
        ])->layout('components.layouts.app', ['title' => ($this->text['name'] ?: __('New product')).' - '.config('app.name')]);
    }

    /**
     * Rows ready to store: empty choices dropped, and a key made from the English label the first time.
     *
     * @return list<array<string, mixed>>
     */
    private function cleanOptions(): array
    {
        $clean = [];

        foreach (array_values($this->options) as $position => $option) {
            $type = OptionType::from($option['type']);
            $base = Str::slug((string) ($option['key'] ?: Str::words($option['label'], 4, '')), '_') ?: 'option';
            $key = $base;
            for ($n = 2; in_array($key, array_column($clean, 'key'), true); $n++) {
                $key = "{$base}_{$n}";
            }

            $clean[] = [
                'key' => $key,
                'type' => $type->value,
                'label' => trim($option['label']),
                'label_es' => trim((string) ($option['label_es'] ?? '')) ?: null,
                'help' => trim((string) ($option['help'] ?? '')) ?: null,
                'help_es' => trim((string) ($option['help_es'] ?? '')) ?: null,
                'choices' => $type->hasChoices() ? array_values(array_filter(array_map(fn (array $choice): array => [
                    'value' => trim((string) ($choice['value'] ?? '')),
                    'label_es' => trim((string) ($choice['label_es'] ?? '')),
                    'color' => $type === OptionType::COLOUR ? trim((string) ($choice['color'] ?? '')) : '',
                ], $option['choices'] ?? []), fn (array $choice): bool => $choice['value'] !== '')) : [],
                'is_required' => (bool) ($option['is_required'] ?? false),
                'ask_when' => trim((string) ($option['ask_when'] ?? '')) ?: null,
                'position' => $position,
            ];
        }

        return $clean;
    }

    /**
     * @return array{value: string, label_es: string, color: string}
     */
    private function blankChoice(): array
    {
        return ['value' => '', 'label_es' => '', 'color' => ''];
    }

    private function authorizeAccess(): void
    {
        abort_unless((bool) auth()->user()?->canManagePricing(), 403);
    }
}
