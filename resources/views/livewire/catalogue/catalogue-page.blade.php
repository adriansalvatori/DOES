<div class="h-full flex flex-col gap-4 min-h-0 overflow-y-auto custom-vertical-scrollbar pb-6">
    <x-ui.page-header :title="__('Website catalogue')" :subtitle="__('What customers see on the website. Costs and suppliers stay in Pricing.')">
        <x-slot:actions>
            <button type="button" class="ui-btn ui-btn-secondary" wire:click="editCategory">{{ __('New category') }}</button>
            <a href="{{ route('catalogue.create') }}" wire:navigate class="ui-btn ui-btn-primary"><x-lucide-plus class="h-4 w-4" aria-hidden="true" /> {{ __('New product') }}</a>
        </x-slot:actions>
        <x-slot:toolbar>
            <div class="relative w-64">
                <x-lucide-search class="pointer-events-none absolute left-2.5 top-2 h-4 w-4 text-ink-3" aria-hidden="true" />
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search products') }}" aria-label="{{ __('Search products') }}" class="ui-input pl-8">
            </div>
        </x-slot:toolbar>
    </x-ui.page-header>

    @if($editingCategory)
        <form wire:submit="saveCategory" class="ui-card grid gap-3 p-4 sm:grid-cols-2" data-category-form>
            <label class="block"><span class="ui-label">{{ __('Name in English') }}</span><input type="text" wire:model="category.name" class="ui-input">@error('category.name')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
            <label class="block"><span class="ui-label">{{ __('Name in Spanish') }}</span><input type="text" wire:model="category.name_es" class="ui-input"></label>
            <label class="block"><span class="ui-label">{{ __('Text in English') }}</span><input type="text" wire:model="category.web_text" class="ui-input"></label>
            <label class="block"><span class="ui-label">{{ __('Text in Spanish') }}</span><input type="text" wire:model="category.web_text_es" class="ui-input"></label>
            <label class="block"><span class="ui-label">{{ __('Position in the menu') }}</span><input type="number" min="0" wire:model="category.sort_order" class="ui-input w-24">@error('category.sort_order')<span class="block text-meta text-danger">{{ $message }}</span>@enderror</label>
            <div class="flex items-end justify-end gap-2">
                <button type="button" class="ui-btn ui-btn-ghost" wire:click="$set('editingCategory', false)">{{ __('Cancel') }}</button>
                <button type="submit" class="ui-btn ui-btn-primary">{{ __('Save') }}</button>
            </div>
        </form>
    @endif

    @forelse($this->categories as $each)
        <section wire:key="category-{{ $each->id }}">
            <div class="mb-2 flex items-center gap-2">
                <h2 class="ui-section-title">{{ $each->name }}</h2>
                <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" wire:click="editCategory({{ $each->id }})">{{ __('Edit') }}</button>
            </div>
            <div class="ui-card">
                @if($each->products->isEmpty())
                    <p class="px-4 py-3 text-body text-ink-3">{{ __('No products yet. The website hides an empty category.') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach($each->products as $product)
                            @php($missing = $product->missingForWebsite())
                            <li wire:key="product-{{ $product->id }}" class="flex items-center gap-3 px-3 py-2">
                                <a href="{{ route('catalogue.edit', $product) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3">
                                    <span class="h-11 w-11 shrink-0 overflow-hidden rounded-control bg-sunken">
                                        @if($product->gallery)<img src="{{ Storage::disk('public')->url($product->gallery[0]) }}" alt="" loading="lazy" class="h-full w-full object-cover">@endif
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-row font-medium text-ink">{{ $product->name }}</span>
                                        <span class="block truncate text-meta text-ink-3">{{ $missing === [] ? $product->summary : __('Needs: :fields', ['fields' => implode(', ', $missing)]) }}</span>
                                    </span>
                                </a>
                                @if($product->variants_count === 0)<x-ui.tag class="max-sm:hidden">{{ __('No prices') }}</x-ui.tag>@endif
                                <button type="button" role="switch" aria-checked="{{ $product->is_on_website ? 'true' : 'false' }}" wire:click="toggleWebsite({{ $product->id }})"
                                    aria-label="{{ __('Show :name on the website', ['name' => $product->name]) }}" class="shrink-0">
                                    @if($product->is_on_website && $missing === [])
                                        <x-ui.tag tone="ok" icon="check">{{ __('On the website') }}</x-ui.tag>
                                    @else
                                        <x-ui.tag :tone="$product->is_on_website ? 'warn' : 'neutral'">{{ __('Hidden') }}</x-ui.tag>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    @empty
        <div class="ui-card"><x-ui.empty icon="shopping-bag" :title="__('No products found')" /></div>
    @endforelse
</div>
