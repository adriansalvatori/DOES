@php
    $labels = [
        'admin' => __('Shop'),
        'manager' => __('Team'),
        'designer' => __('My day'),
        'reviewer' => __('Reviews'),
        'customer_service' => __('Clients'),
        'sales' => __('Sales'),
    ];
    $roleNames = [
        'admin' => __('Administrator'),
        'manager' => __('Coordinator / PM'),
        'designer' => __('Designer'),
        'reviewer' => __('Reviewer'),
        'customer_service' => __('Customer service'),
        'sales' => __('Sales'),
    ];
    $person = $personId !== null ? $this->people->firstWhere('id', $personId) : null;
    $previewing = $this->previewing;
@endphp
<div class="h-full flex flex-col gap-4 min-h-0 overflow-y-auto custom-vertical-scrollbar pb-6">
    <x-ui.page-header :title="__('Today')" :subtitle="ucfirst($today->isoFormat('dddd, LL')).' · '.($person?->name ?? auth()->user()->name)">
        @if(count($this->available) > 1 || $this->people->count() > 1)
            <x-slot:toolbar>
                @if(count($this->available) > 1)
                    <div class="flex flex-wrap items-center gap-1 rounded-control bg-sunken p-0.5" role="tablist" aria-label="{{ __('Dashboard') }}">
                        @if($this->canPreview)
                            <span class="px-2 text-meta text-ink-3">{{ __('View as') }}</span>
                        @endif
                        @foreach($this->available as $key)
                            <button type="button" role="tab" wire:click="show('{{ $key }}')" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                                    @class(['ui-btn ui-btn-sm', 'ui-btn-secondary' => $view === $key, 'ui-btn-ghost' => $view !== $key])>
                                {{ $this->canPreview ? $roleNames[$key] : ($key === 'designer' && ! in_array('designer', $this->own, true) ? __('Designers') : $labels[$key]) }}
                            </button>
                        @endforeach
                    </div>
                @endif
                @if($this->people->count() > 1)
                    <select wire:change="pickPerson($event.target.value ? Number($event.target.value) : null)" class="ui-select w-auto" aria-label="{{ __('Person') }}">
                        @foreach($this->people as $candidate)
                            <option value="{{ $candidate->id }}" @selected($candidate->id === $personId)>{{ $candidate->name }}</option>
                        @endforeach
                    </select>
                @endif
            </x-slot:toolbar>
        @endif
    </x-ui.page-header>

    @if($previewing)
        <div class="flex items-center gap-2 rounded-control border border-info/30 bg-info-soft px-3 py-2 text-meta text-info" role="status">
            <x-lucide-eye class="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>{{ __('Preview: this is what :who sees. Read-only.', ['who' => $person?->name ?? $roleNames[$view] ?? '']) }}</span>
        </div>
    @endif

    @switch($view)
        @case('admin')
            <livewire:today.manager-dashboard :with-pulse="true" :read-only="$previewing" :key="'admin-'.($previewing ? 'p' : 'o')" />
            @break
        @case('manager')
            <livewire:today.manager-dashboard :read-only="$previewing" :key="'manager-'.($previewing ? 'p' : 'o')" />
            @break
        @case('designer')
            <livewire:today.designer-dashboard :person-id="$personId" :read-only="$previewing" :key="'designer-'.$personId.'-'.($previewing ? 'p' : 'o')" />
            @break
        @case('reviewer')
            <livewire:today.reviewer-section :reviewer-id="$personId" :read-only="$previewing" :key="'reviewer-'.$personId.'-'.($previewing ? 'p' : 'o')" />
            @break
        @case('customer_service')
            <livewire:today.customer-service-dashboard :person-id="$personId" :read-only="$previewing" :key="'cs-'.$personId.'-'.($previewing ? 'p' : 'o')" />
            @break
        @case('sales')
            <livewire:today.sales-dashboard key="sales" />
            @break
        @default
            <div class="ui-card">
                <x-ui.empty icon="check-circle-2" :title="__('Nothing for you today')" :description="__('Your role has no daily list. Use the Board or Work orders to find work.')" />
            </div>
    @endswitch
</div>
