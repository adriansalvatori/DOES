<form wire:submit="save" class="h-full flex flex-col gap-4 min-h-0 overflow-y-auto custom-vertical-scrollbar pb-6">
    <x-ui.page-header :title="$text['name'] ?: __('New product')" :subtitle="__('What customers see. Costs and suppliers are in Pricing.')">
        <x-slot:actions>
            <a href="{{ route('catalogue') }}" wire:navigate class="ui-btn ui-btn-ghost">{{ __('Back to the catalogue') }}</a>
            @if($saved)<span class="text-body text-ok-ink" role="status">{{ __('Saved') }}</span>@endif
            <button type="submit" class="ui-btn ui-btn-primary" wire:loading.attr="disabled" wire:target="save,pictures">{{ __('Save') }}</button>
        </x-slot:actions>
    </x-ui.page-header>

    @if($errors->any())
        <p class="rounded-control bg-danger-soft px-3 py-2 text-body text-danger" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-4">
            <section class="ui-card grid gap-3 p-4 sm:grid-cols-2">
                <h2 class="ui-section-title sm:col-span-2">{{ __('Name and text') }}</h2>
                <label class="block"><span class="ui-label">{{ __('Name in English') }}</span><input type="text" wire:model="text.name" class="ui-input">@error('text.name')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Name in Spanish') }}</span><input type="text" wire:model="text.name_es" class="ui-input">@error('text.name_es')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Summary in English') }}</span><textarea wire:model="text.summary" rows="2" class="ui-input"></textarea>@error('text.summary')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Summary in Spanish') }}</span><textarea wire:model="text.summary_es" rows="2" class="ui-input"></textarea>@error('text.summary_es')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Text in English') }}</span><textarea wire:model="text.web_text" rows="6" class="ui-input"></textarea>@error('text.web_text')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Text in Spanish') }}</span><textarea wire:model="text.web_text_es" rows="6" class="ui-input"></textarea>@error('text.web_text_es')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Specifications in English, one per line') }}</span><textarea wire:model="text.web_specs" rows="5" class="ui-input"></textarea>@error('text.web_specs')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Specifications in Spanish, one per line') }}</span><textarea wire:model="text.web_specs_es" rows="5" class="ui-input"></textarea>@error('text.web_specs_es')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Production time in English, without delivery') }}</span><input type="text" wire:model="text.production_time" class="ui-input">@error('text.production_time')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="ui-label">{{ __('Production time in Spanish, without delivery') }}</span><input type="text" wire:model="text.production_time_es" class="ui-input">@error('text.production_time_es')<span class="text-meta text-danger">{{ $message }}</span>@enderror</label>
            </section>

            <section class="ui-card p-4">
                <h2 class="ui-section-title">{{ __('Pictures') }}</h2>
                <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach($gallery as $index => $path)
                        <li wire:key="picture-{{ $path }}">
                            <img src="{{ Storage::disk('public')->url($path) }}" alt="" class="aspect-square w-full rounded-control bg-sunken object-cover">
                            <span class="mt-1 flex items-center gap-1">
                                @if($index === 0)<span class="flex-1 text-meta text-ink-2">{{ __('Main picture') }}</span>@else
                                    <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm flex-1" wire:click="makeMain({{ $index }})">{{ __('Make main') }}</button>
                                @endif
                                <button type="button" class="ui-btn ui-btn-ghost ui-btn-icon ui-btn-sm" wire:click="removePicture({{ $index }})" aria-label="{{ __('Remove picture') }}"><x-lucide-x class="h-4 w-4" aria-hidden="true" /></button>
                            </span>
                        </li>
                    @endforeach
                    <li>
                        <label class="flex aspect-square w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-control border border-dashed border-line-strong text-meta text-ink-3 focus-within:outline-2 hover:bg-sunken">
                            <x-lucide-image-plus class="h-5 w-5" aria-hidden="true" />
                            <span wire:loading.remove wire:target="pictures">{{ __('Add pictures') }}</span>
                            <span wire:loading wire:target="pictures">{{ __('Uploading…') }}</span>
                            <input type="file" multiple accept="image/jpeg,image/png,image/webp" wire:model="pictures" class="sr-only">
                        </label>
                    </li>
                </ul>
                <p class="mt-2 text-meta text-ink-3">{{ __('Square ones look best.') }}</p>
            </section>

            <section class="ui-card p-4">
                <h2 class="ui-section-title">{{ __('Options in the quote form') }}</h2>
                <p class="mt-0.5 text-meta text-ink-3">{{ __('What the website asks about this product. Two or three is plenty; customers can send without answering.') }}</p>
                <div class="mt-3 space-y-4">
                    @foreach($options as $index => $option)
                        <div wire:key="option-{{ $index }}-{{ $option['key'] }}" class="rounded-control border border-line p-3" data-option>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="block"><span class="ui-label">{{ __('Question in English') }}</span><input type="text" wire:model="options.{{ $index }}.label" class="ui-input"></label>
                                <label class="block"><span class="ui-label">{{ __('Question in Spanish') }}</span><input type="text" wire:model="options.{{ $index }}.label_es" class="ui-input"></label>
                                <label class="block"><span class="ui-label">{{ __('Kind of answer') }}</span>
                                    <select wire:model.live="options.{{ $index }}.type" class="ui-select">
                                        @foreach(\App\Domain\Catalogue\Enums\OptionType::cases() as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="flex items-center gap-2 self-end pb-2 text-body text-ink-2"><input type="checkbox" wire:model="options.{{ $index }}.is_required" class="ui-check"> {{ __('We need this to quote') }}</label>
                            </div>
                            @if(\App\Domain\Catalogue\Enums\OptionType::tryFrom($option['type'])?->hasChoices())
                                <div class="mt-3 space-y-2">
                                    @foreach($option['choices'] as $number => $choice)
                                        <div class="flex items-center gap-2" wire:key="choice-{{ $index }}-{{ $number }}">
                                            <input type="text" wire:model="options.{{ $index }}.choices.{{ $number }}.value" class="ui-input min-w-0 flex-1" placeholder="{{ __('Choice in English') }}" aria-label="{{ __('Choice in English') }}">
                                            <input type="text" wire:model="options.{{ $index }}.choices.{{ $number }}.label_es" class="ui-input min-w-0 flex-1" placeholder="{{ __('Choice in Spanish') }}" aria-label="{{ __('Choice in Spanish') }}">
                                            @if($option['type'] === 'colour')<input type="text" wire:model="options.{{ $index }}.choices.{{ $number }}.color" class="ui-input w-24" placeholder="#c8102e" aria-label="{{ __('Color code') }}">@endif
                                            <button type="button" class="ui-btn ui-btn-ghost ui-btn-icon ui-btn-sm" wire:click="removeChoice({{ $index }}, {{ $number }})" aria-label="{{ __('Remove choice') }}"><x-lucide-x class="h-4 w-4" aria-hidden="true" /></button>
                                        </div>
                                    @endforeach
                                    <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" wire:click="addChoice({{ $index }})"><x-lucide-plus class="h-4 w-4" aria-hidden="true" /> {{ __('Add choice') }}</button>
                                </div>
                            @endif
                            <details class="mt-3">
                                <summary class="cursor-pointer text-meta text-ink-3">{{ __('Hint and conditions') }}</summary>
                                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                    <label class="block"><span class="ui-label">{{ __('Hint in English') }}</span><input type="text" wire:model="options.{{ $index }}.help" class="ui-input"></label>
                                    <label class="block"><span class="ui-label">{{ __('Hint in Spanish') }}</span><input type="text" wire:model="options.{{ $index }}.help_es" class="ui-input"></label>
                                    <label class="block sm:col-span-2"><span class="ui-label">{{ __('Only ask when (short name=choice)') }}</span><input type="text" wire:model="options.{{ $index }}.ask_when" class="ui-input" placeholder="sides=Two sides"></label>
                                    @if($option['key'])<p class="text-meta text-ink-3 sm:col-span-2">{{ __('Short name: :key', ['key' => $option['key']]) }}</p>@endif
                                </div>
                            </details>
                            <div class="mt-2 flex justify-end gap-1">
                                @if($index > 0)<button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" wire:click="moveOptionUp({{ $index }})">{{ __('Move up') }}</button>@endif
                                <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" wire:click="removeOption({{ $index }})">{{ __('Remove') }}</button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="ui-btn ui-btn-secondary mt-3" wire:click="addOption"><x-lucide-plus class="h-4 w-4" aria-hidden="true" /> {{ __('Add option') }}</button>
            </section>
        </div>

        <aside class="ui-card space-y-4 p-4">
            <label class="flex items-center gap-2 text-row font-medium text-ink"><input type="checkbox" wire:model="isOnWebsite" class="ui-check"> {{ __('Show on the website') }}</label>
            @error('isOnWebsite')<p class="text-meta text-danger">{{ $message }}</p>@enderror
            <label class="flex items-center gap-2 text-body text-ink-2"><input type="checkbox" wire:model="isPopular" class="ui-check"> {{ __('Popular') }}</label>
            <label class="block"><span class="ui-label">{{ __('Category') }}</span>
                <select wire:model="categoryId" class="ui-select">
                    <option value="">{{ __('Choose a category') }}</option>
                    @foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                </select>
            </label>
            <label class="block"><span class="ui-label">{{ __('Show their logo on') }}</span>
                <select wire:model="preview" class="ui-select">
                    @foreach(\App\Domain\Catalogue\Enums\LogoPreview::cases() as $each)<option value="{{ $each->value }}">{{ $each->label() }}</option>@endforeach
                </select>
            </label>
            <label class="block"><span class="ui-label">{{ __('Position') }}</span><input type="number" min="0" wire:model="sortOrder" class="ui-input w-24"></label>
            @if($product)
                <div class="space-y-1 border-t border-line pt-3 text-meta text-ink-3">
                    <p>{{ __('Address on the website: :slug', ['slug' => $product->slug]) }}</p>
                    <p>{{ trans_choice('{0} No variants or prices yet|{1} 1 variant with prices|[2,*] :count variants with prices', $product->variants_count, ['count' => $product->variants_count]) }} · <a href="{{ route('pricing') }}" wire:navigate class="underline">{{ __('Pricing & Calculator') }}</a></p>
                </div>
            @endif
        </aside>
    </div>
</form>
