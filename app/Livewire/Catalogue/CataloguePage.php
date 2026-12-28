<?php

namespace App\Livewire\Catalogue;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Every product by category, and whether the website shows it. Prices and suppliers stay in Pricing.
 */
class CataloguePage extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    public ?int $categoryId = null;

    public bool $editingCategory = false;

    /** @var array{name: string, name_es: string, web_text: string, web_text_es: string, sort_order: int|string} */
    public array $category = ['name' => '', 'name_es' => '', 'web_text' => '', 'web_text_es' => '', 'sort_order' => 0];

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    public function editCategory(?int $id = null): void
    {
        $category = $id === null ? new ProductCategory(['sort_order' => (int) ProductCategory::max('sort_order') + 1]) : ProductCategory::findOrFail($id);
        $this->resetValidation();
        $this->categoryId = $id;
        $this->category = [
            'name' => (string) $category->name,
            'name_es' => (string) $category->name_es,
            'web_text' => (string) $category->web_text,
            'web_text_es' => (string) $category->web_text_es,
            'sort_order' => (int) $category->sort_order,
        ];
        $this->editingCategory = true;
    }

    public function saveCategory(): void
    {
        $data = $this->validate([
            'category.name' => ['required', 'string', 'max:255', Rule::unique('product_categories', 'name')->ignore($this->categoryId)],
            'category.name_es' => ['nullable', 'string', 'max:255'],
            'category.web_text' => ['nullable', 'string', 'max:500'],
            'category.web_text_es' => ['nullable', 'string', 'max:500'],
            'category.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ])['category'];

        ProductCategory::query()->findOrNew($this->categoryId)->fill(array_map(fn ($value) => is_string($value) ? (trim($value) ?: null) : $value, $data))->save();
        $this->editingCategory = false;
        unset($this->categories);
    }

    public function toggleWebsite(int $id): void
    {
        $product = Product::query()->findOrFail($id);

        if (! $product->is_on_website && $product->missingForWebsite() !== []) {
            $this->redirectRoute('catalogue.edit', ['product' => $id], navigate: true);

            return;
        }

        $product->update(['is_on_website' => ! $product->is_on_website]);
        unset($this->categories);
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ProductCategory::query()
            ->with(['products' => fn ($query) => $query->where('is_active', true)->search($this->search)->withCount('variants', 'options')])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->when(trim($this->search) !== '', fn (Collection $found) => $found->filter(fn (ProductCategory $category): bool => $category->products->isNotEmpty())->values());
    }

    public function render(): View
    {
        return view('livewire.catalogue.catalogue-page')
            ->layout('components.layouts.app', ['title' => __('Website catalogue').' - '.config('app.name')]);
    }

    private function authorizeAccess(): void
    {
        abort_unless((bool) auth()->user()?->canManagePricing(), 403);
    }
}
