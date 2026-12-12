@php
    $columns = \App\Livewire\Overview\OverviewPage::COLUMNS;
    $rows = $this->rows;
    $counts = $this->tabCounts;
    $config = [
        'columns' => collect($columns)->map(fn (array $column, string $key): array => ['key' => $key, 'label' => $column[0] !== '' ? __($column[0]) : '', 'width' => $column[1], 'pinnable' => $column[2]])->values(),
        'defaultPins' => \App\Livewire\Overview\OverviewPage::DEFAULT_PINS,
        'designers' => collect($this->designerOptions)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
        'installationTypes' => $this->installationTypes,
        'groups' => $this->installationGroups(),
        'notSaved' => __('Not saved.'),
    ];
@endphp
<div class="h-full flex flex-col gap-3 min-h-0"
     x-data="overviewGrid(@js($config))"
     x-on:overview-start-over.window="$refs.scroller.scrollTop = 0; allOpen = false"
     x-on:keydown.window.meta.f.prevent="$refs.search.focus(); $refs.search.select()"
     x-on:keydown.window.ctrl.f.prevent="$refs.search.focus(); $refs.search.select()">
    <style>
        @foreach($columns as $key => $column)
            .ov-c-{{ $key }} { width: {{ $column[1] }}px; min-width: {{ $column[1] }}px; max-width: {{ $column[1] }}px; }
        @endforeach
        .ui-cell-input.is-wo:not(:focus):not(:placeholder-shown) { field-sizing: content; max-width: 100%; height: 18px; background: var(--color-wo); color: #fff; font-weight: 700; border-radius: 4px; padding: 0 6px; }
        .ui-cell-input.is-wo::placeholder { color: var(--color-danger); font-weight: 600; }
        .ui-cell-input[type="date"][data-original=""]:not(:focus) { color: transparent; }
        tr.is-open .ov-chevron { transform: rotate(90deg); }
    </style>
    <style x-text="pinCss"></style>

    <x-ui.page-header :title="__('Overview')" :count="$rows->total()">
        <x-slot:toolbar>
            <div class="flex flex-wrap items-center gap-1 rounded-control bg-sunken p-0.5" role="tablist">
                @foreach(['all' => __('All'), 'active' => __('Active'), 'production' => __('Production'), 'done' => __('Done'), 'backlog' => __('Backlog')] as $key => $label)
                    <button type="button" role="tab" wire:click="setTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class(['ui-btn ui-btn-sm gap-1.5', 'ui-btn-secondary' => $tab === $key, 'ui-btn-ghost' => $tab !== $key])>
                        {{ $label }}
                        <span class="tabular-nums text-ink-3">{{ number_format($counts[$key] ?? 0) }}</span>
                    </button>
                @endforeach
            </div>
        </x-slot:toolbar>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center gap-2">
        <div class="relative w-64">
            <x-lucide-search class="pointer-events-none absolute left-2.5 top-2 h-4 w-4 text-ink-3" />
            <input type="text" x-ref="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search all...') }}" class="ui-input pl-8 pr-12">
            <span class="ui-kbd pointer-events-none absolute right-1.5 top-1.5 hidden lg:inline-flex">⌘F</span>
        </div>
        <input type="text" wire:model.live.debounce.300ms="workOrderNumber" placeholder="{{ __('WO filter (e.g. 1234)') }}" class="ui-input w-40">
        <x-lists.combo-filter model="clientId" :value="$clientId ?? 'all'" :all-label="__('All clients')" :options="$this->clientOptions" :search-placeholder="__('Search company...')" />
        <x-lists.combo-filter model="assigneeId" :value="$assigneeId ?? 'all'" :all-label="__('All Designers')" :options="$this->designerOptions" :search-placeholder="__('Search designer...')" />
        <select wire:model.live="installation" class="ui-select w-40" aria-label="{{ __('Installation') }}">
            <option value="">{{ __('Any installation') }}</option>
            <option value="NONE">{{ __('Empty (no info)') }}</option>
            @foreach($this->installationTypes as $type)
                <option value="{{ $type['name'] }}">{{ $type['name'] }}</option>
            @endforeach
        </select>
        <select wire:model.live="review" class="ui-select w-40" aria-label="{{ __('Estimate review') }}">
            <option value="">{{ __('Any review') }}</option>
            <option value="NONE">{{ __('Not reviewed') }}</option>
            <option value="CS">{{ __('Reviewed by :name', ['name' => 'CS']) }}</option>
            <option value="CAMILA">{{ __('Reviewed by :name', ['name' => 'Camila']) }}</option>
        </select>
        <button type="button" class="ui-chip" wire:click="$toggle('urgent')" aria-pressed="{{ $urgent ? 'true' : 'false' }}">{{ __('Urgent') }}</button>
        <button type="button" class="ui-chip" wire:click="$toggle('withDueDate')" aria-pressed="{{ $withDueDate ? 'true' : 'false' }}">{{ __('With due date') }}</button>
        <div class="ml-auto flex items-center gap-1">
            <div class="relative">
                <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" x-on:click="columnsOpen = ! columnsOpen" x-bind:aria-expanded="columnsOpen">
                    <x-lucide-pin class="h-4 w-4" aria-hidden="true" /> {{ __('Columns') }}
                </button>
                <div x-show="columnsOpen" x-cloak x-on:click.outside="columnsOpen = false" class="absolute right-0 top-full z-40 mt-1 w-60 rounded-card border border-line bg-surface p-1.5 shadow-menu">
                    <p class="px-2 pb-1 pt-0.5 text-meta text-ink-3">{{ __('Pinned columns stay on screen while you scroll sideways.') }}</p>
                    <template x-for="column in config.columns.filter((each) => each.pinnable)" x-bind:key="column.key">
                        <label class="flex cursor-pointer items-center gap-2 rounded-control px-2 py-1 text-meta text-ink hover:bg-sunken">
                            <input type="checkbox" class="rounded border-line-strong" x-bind:checked="pins.includes(column.key)" x-on:change="togglePin(column.key)">
                            <span x-text="column.label"></span>
                        </label>
                    </template>
                    <button type="button" class="mt-1 w-full rounded-control px-2 py-1 text-left text-meta text-ink-3 hover:bg-sunken hover:text-ink" x-on:click="resetPins()">{{ __('Back to default') }}</button>
                </div>
            </div>
            <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" x-on:click="toggleAll()">
                <x-lucide-chevrons-up-down class="h-4 w-4" aria-hidden="true" />
                <span x-text="allOpen ? @js(__('Collapse all')) : @js(__('Expand all'))"></span>
            </button>
        </div>
    </div>

    @if($this->activeFilters !== [])
        <div class="-mt-1 flex flex-wrap items-center gap-1.5">
            @foreach($this->activeFilters as $filter => $label)
                <button type="button" wire:click="clearFilter('{{ $filter }}')" class="inline-flex h-6 items-center gap-1 rounded-full bg-sunken pl-2.5 pr-1.5 text-meta text-ink hover:bg-line" title="{{ __('Remove filter') }}">
                    {{ $label }}
                    <x-lucide-x class="h-3 w-3 text-ink-3" aria-hidden="true" />
                </button>
            @endforeach
            <button type="button" wire:click="resetFilters" class="ui-btn ui-btn-ghost ui-btn-sm">{{ __('Clear') }}</button>
        </div>
    @endif

    <div class="ui-card min-h-0 flex-1 overflow-auto custom-vertical-scrollbar" data-overview-grid x-ref="scroller" x-on:scroll.passive="scrolled()">
        <table class="ui-grid ov-grid" x-ref="grid">
            <thead>
                <tr>
                    @foreach($columns as $key => $column)
                        <th class="ov-c-{{ $key }}" @if($key === 'checked') title="{{ __('Checked') }}" @endif>
                            @if($key === 'checked')
                                <x-lucide-check class="mx-auto h-3.5 w-3.5" aria-hidden="true" /><span class="sr-only">{{ __('Checked') }}</span>
                            @elseif($column[0] !== '')
                                {{ __($column[0]) }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody x-ref="body">
                @island(name: 'rows', always: true)
                    @foreach($this->rows as $row)
                        @include('livewire.overview-page.partials.row', ['row' => $row, 'installationTypes' => $this->installationTypes])
                    @endforeach
                    @if($this->page === 1 && $this->rows->isEmpty())
                        <tr><td colspan="{{ count(\App\Livewire\Overview\OverviewPage::COLUMNS) }}" class="h-auto!"><x-ui.empty icon="inbox" :title="__('No orders found for this view.')" /></td></tr>
                    @endif
                @endisland
            </tbody>
        </table>

        <div class="sticky left-0 flex items-center gap-3 px-3 py-3 text-meta text-ink-3" x-ref="total" data-total="{{ $rows->total() }}">
            <span x-show="total > 0">{{ __('Showing') }} <span class="tabular-nums" x-text="shown.toLocaleString()"></span> / <span class="tabular-nums" x-text="total.toLocaleString()"></span></span>
            <span x-show="shown < total" wire:intersect.margin.600px="loadMore" wire:island.append="rows">
                <span wire:loading.remove wire:target="loadMore">{{ __('Scroll for more') }}</span>
                <span wire:loading wire:target="loadMore">{{ __('Loading...') }}</span>
            </span>
        </div>
    </div>

    {{-- One popup of each kind for the whole grid, placed under the cell that opened it. --}}
    <div x-show="pop.type === 'designer'" x-cloak x-bind:style="pop.style" x-on:click.outside="outside()" x-on:keydown.escape.stop="closePop(true)"
         class="fixed z-60 rounded-card border border-line bg-surface p-1.5 shadow-menu">
        <input type="text" x-ref="search_designer" x-model="pop.query" class="ui-input h-7 text-meta" placeholder="{{ __('Search designer...') }}"
               x-on:keydown.enter.prevent="designerMatches.length && pickDesigner(designerMatches[0].id)">
        <div class="mt-1 max-h-60 overflow-y-auto">
            <template x-for="person in designerMatches" x-bind:key="person.id">
                <button type="button" class="flex w-full rounded-control px-2 py-1 text-left text-meta text-ink hover:bg-sunken focus:bg-sunken focus:outline-none" x-on:click="pickDesigner(person.id)" x-text="person.name"></button>
            </template>
            <button type="button" class="flex w-full rounded-control px-2 py-1 text-left text-meta text-ink-3 hover:bg-sunken focus:bg-sunken focus:outline-none" x-on:click="pickDesigner(null)">{{ __('Nobody') }}</button>
        </div>
    </div>

    <div x-show="pop.type === 'review'" x-cloak x-bind:style="pop.style" x-on:click.outside="outside()" x-on:keydown.escape.stop="closePop(true)"
         class="fixed z-60 rounded-card border border-line bg-surface p-1 shadow-menu" role="menu">
        <p class="px-2 py-1 text-meta text-ink-3">{{ __('Estimate reviewed by') }}</p>
        @foreach(['CS' => 'CS', 'CAMILA' => 'Camila', '' => __('Nobody')] as $value => $label)
            <button type="button" role="menuitem" class="flex w-full items-center justify-between rounded-control px-2 py-1 text-left text-meta text-ink hover:bg-sunken focus:bg-sunken focus:outline-none"
                    x-on:click="pickReview(@js($value))" x-bind:class="pop.value === @js($value) && 'font-semibold'">
                {{ $label }} <x-lucide-check class="h-3.5 w-3.5" x-show="pop.value === '{{ $value }}'" aria-hidden="true" />
            </button>
        @endforeach
    </div>

    <div x-show="pop.type === 'installation'" x-cloak x-bind:style="pop.style" x-on:click.outside="outside()" x-on:keydown.escape.stop="closePop(true)"
         class="fixed z-60 max-h-104 overflow-y-auto rounded-card border border-line bg-surface p-2 shadow-menu">
        <input type="text" x-ref="search_installation" x-model="pop.query" class="ui-input h-7 text-meta" placeholder="{{ __('Search...') }}"
               x-on:keydown.enter.prevent="installationMatches.length && toggleType(installationMatches[0].name)">
        <template x-for="[kind, label] in Object.entries(config.groups)" x-bind:key="kind">
            <div x-show="installationMatches.some((type) => (type.kind || '') === kind)" class="mt-2">
                <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-3">
                    <span x-text="label"></span>
                    <span x-show="kind === 'fulfillment'" class="font-normal normal-case tracking-normal">· {{ __('one') }}</span>
                </p>
                <div class="flex flex-wrap gap-1">
                    <template x-for="type in installationMatches.filter((each) => (each.kind || '') === kind)" x-bind:key="type.name">
                        <button type="button" class="ui-pill h-6 gap-1 px-2 transition" x-bind:style="type.style"
                                x-bind:class="hasType(type.name) ? 'ring-2 ring-ink ring-offset-1' : 'opacity-55 hover:opacity-100'"
                                x-on:click="toggleType(type.name)">
                            <x-lucide-check class="h-3 w-3" x-show="hasType(type.name)" aria-hidden="true" />
                            <span x-text="type.name"></span>
                        </button>
                    </template>
                </div>
            </div>
        </template>
        @if(auth()->user()?->isAdmin())
            <a href="{{ route('settings.installation-types') }}" wire:navigate class="mt-3 inline-flex items-center gap-1 text-meta text-ink-3 hover:text-ink">
                <x-lucide-settings class="h-3.5 w-3.5" aria-hidden="true" /> {{ __('Manage types') }}
            </a>
        @endif
    </div>

    <div x-show="confirm.open" x-cloak x-bind:style="confirm.style" x-on:click.outside="if (Date.now() - confirm.opened > 300) { cancelConfirm() }" x-on:keydown.escape.prevent.stop="cancelConfirm()"
         class="fixed z-60 flex items-center gap-2 rounded-card border border-line bg-surface px-2.5 py-2 text-meta shadow-menu" role="dialog" aria-label="{{ __('Confirm change') }}">
        <span class="font-medium text-ink-2" x-text="confirm.label"></span>
        <span class="text-ink-3" x-text="confirm.from || '—'"></span>
        <x-lucide-arrow-right class="h-3.5 w-3.5 text-ink-3" aria-hidden="true" />
        <span class="font-semibold text-ink" x-text="confirm.to || '—'"></span>
        <button type="button" x-ref="confirmSave" class="ui-btn ui-btn-primary ui-btn-sm" x-on:click="acceptConfirm()">{{ __('Save') }} <span class="ui-kbd border-white/30 text-white/80">↵</span></button>
        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" x-on:click="cancelConfirm()">{{ __('Cancel') }}</button>
    </div>
</div>
