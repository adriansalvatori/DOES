@php($lead = $this->lead)
<div class="h-full flex flex-col gap-4 min-h-0 overflow-y-auto custom-vertical-scrollbar pb-6" wire:poll.60s.visible>
    <x-ui.page-header :title="__('Leads')" :subtitle="__('Quote requests from the website that are not work orders yet.')" @class(['max-lg:hidden' => $lead])>
        <x-slot:toolbar>
            <div class="flex max-w-full items-center gap-1 overflow-x-auto rounded-control bg-sunken p-0.5" role="tablist">
                @foreach(['open' => __('Open'), ...collect(\App\Domain\Leads\Enums\LeadStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])] as $key => $label)
                    <button type="button" role="tab" wire:key="tab-{{ $key }}" wire:click="setTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class(['ui-btn ui-btn-sm shrink-0', 'ui-btn-secondary' => $tab === $key, 'ui-btn-ghost' => $tab !== $key])>
                        {{ $label }} <span class="tabular-nums text-ink-3">{{ $this->counts[$key] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>
            <div class="relative w-64">
                <x-lucide-search class="pointer-events-none absolute left-2.5 top-2 h-4 w-4 text-ink-3" aria-hidden="true" />
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search name, phone or product') }}" aria-label="{{ __('Search name, phone or product') }}" class="ui-input pl-8">
            </div>
        </x-slot:toolbar>
    </x-ui.page-header>

    <div class="grid items-start gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div @class(['ui-card min-w-0', 'max-lg:hidden' => $lead])>
            @if($this->leads->isEmpty())
                <x-ui.empty icon="inbox" :title="__('No leads here')" :description="__('A quote sent on the website shows up here right away.')" />
            @else
                <ul class="divide-y divide-line">
                    @foreach($this->leads as $row)
                        <li wire:key="lead-{{ $row->id }}">
                            <button type="button" wire:click="openLead({{ $row->id }})" @class(['block w-full px-3 py-2.5 text-left hover:bg-sunken', 'bg-sunken' => $leadId === $row->id]) data-lead="{{ $row->id }}">
                                <span class="flex items-center gap-2">
                                    <span class="min-w-0 flex-1 truncate text-row font-medium text-ink">{{ $row->displayName() }}</span>
                                    <span class="shrink-0 text-meta text-ink-3">{{ $row->submitted_at->diffForHumans(short: true) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-center gap-2">
                                    <span class="min-w-0 flex-1 truncate text-meta text-ink-2">{{ $row->summary() ?: ($row->message ?: '—') }}</span>
                                    <x-ui.tag :tone="$row->status->tone()">{{ $row->status->label() }}</x-ui.tag>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($this->leads->hasPages())
                <div class="border-t border-line p-2">{{ $this->leads->links() }}</div>
            @endif
        </div>

        @if($lead)
            <div class="min-w-0 space-y-3" wire:key="detail-{{ $lead->id }}">
                <div class="ui-card p-4">
                    <button type="button" wire:click="closeLead" class="ui-btn ui-btn-ghost ui-btn-sm mb-2 lg:hidden"><x-lucide-arrow-left class="h-4 w-4" aria-hidden="true" /> {{ __('Leads') }}</button>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h2 class="text-title font-semibold text-ink">{{ $lead->displayName() }}</h2>
                                <x-ui.tag :tone="$lead->status->tone()">{{ $lead->status->label() }}</x-ui.tag>
                            </div>
                            <p class="mt-0.5 text-meta text-ink-3">
                                {{ $lead->submitted_at->isoFormat('LLL') }}@if($lead->language) · {{ $lead->language === 'es' ? __('Wrote in Spanish') : __('Wrote in English') }}@endif @if($lead->lost_reason) · {{ $lead->lost_reason->label() }}@endif
                            </p>
                        </div>
                        @if($lead->workOrder)
                            <a href="{{ route('work-orders.show', $lead->workOrder) }}" wire:navigate class="ui-btn ui-btn-secondary">{{ $lead->workOrder->number ?: __('Work order') }} <x-lucide-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
                        @elseif($lead->status !== \App\Domain\Leads\Enums\LeadStatus::WON)
                            @can('createWorkOrder', \App\Domain\Delivery\Models\Deliverable::class)
                                <button type="button" class="ui-btn ui-btn-primary" wire:click="$dispatch('open-create-work-order', { leadId: {{ $lead->id }} })" data-convert-lead>
                                    <x-lucide-clipboard-plus class="h-4 w-4" aria-hidden="true" /> {{ __('Turn into work order') }}
                                </button>
                            @endcan
                        @endif
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if($lead->phone)
                            <a href="{{ $lead->whatsappUrl() }}" target="_blank" rel="noopener" class="ui-btn ui-btn-secondary ui-btn-sm"><x-lucide-message-circle class="h-4 w-4" aria-hidden="true" /> WhatsApp</a>
                            <a href="tel:{{ $lead->phone_digits }}" class="ui-btn ui-btn-secondary ui-btn-sm tabular-nums"><x-lucide-phone class="h-4 w-4" aria-hidden="true" /> {{ $lead->phone }}</a>
                        @endif
                        @if($lead->email)
                            <a href="mailto:{{ $lead->email }}" class="ui-btn ui-btn-secondary ui-btn-sm"><x-lucide-mail class="h-4 w-4" aria-hidden="true" /> {{ $lead->email }}</a>
                        @endif
                    </div>

                    @if($lead->status !== \App\Domain\Leads\Enums\LeadStatus::WON)
                        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-line pt-3">
                            @foreach([\App\Domain\Leads\Enums\LeadStatus::NEW, \App\Domain\Leads\Enums\LeadStatus::CONTACTED, \App\Domain\Leads\Enums\LeadStatus::QUOTED, \App\Domain\Leads\Enums\LeadStatus::LOST] as $status)
                                <button type="button" wire:click="setStatus('{{ $status->value }}')" @class(['ui-btn ui-btn-sm', 'ui-btn-secondary' => $lead->status === $status, 'ui-btn-ghost' => $lead->status !== $status]) aria-pressed="{{ $lead->status === $status ? 'true' : 'false' }}">{{ $status->label() }}</button>
                            @endforeach
                            <select wire:change="assign($event.target.value)" class="ui-select ml-auto w-auto" aria-label="{{ __('Who follows up') }}">
                                <option value="">{{ __('Nobody assigned') }}</option>
                                @foreach($this->team as $person)
                                    <option value="{{ $person->id }}" @selected($lead->assignee_id === $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if($choosingReason)
                            <div class="mt-3 flex flex-wrap items-center gap-2" data-lost-reasons>
                                <span class="text-body text-ink-2">{{ __('Why was it lost?') }}</span>
                                @foreach(\App\Domain\Leads\Enums\LostReason::cases() as $reason)
                                    <button type="button" wire:click="lose('{{ $reason->value }}')" class="ui-btn ui-btn-secondary ui-btn-sm">{{ $reason->label() }}</button>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>

                @if($lead->client || $lead->contact)
                    <div class="ui-card flex flex-wrap items-center gap-2 px-4 py-3">
                        <x-lucide-link class="h-4 w-4 text-ink-3" aria-hidden="true" />
                        <span class="min-w-0 flex-1 text-body text-ink">{{ implode(' · ', array_filter([\App\Support\TitleCase::from($lead->client?->name), \App\Support\TitleCase::from($lead->contact?->name)])) }}</span>
                        @if(! $lead->work_order_id)
                            <button type="button" wire:click="unlink" class="ui-btn ui-btn-ghost ui-btn-sm">{{ __('Unlink') }}</button>
                        @endif
                    </div>
                @elseif($this->matches !== [])
                    <div class="ui-card px-4 py-3" data-lead-matches>
                        <h3 class="ui-section-title">{{ __('We may already know them') }}</h3>
                        <ul class="mt-2 space-y-1.5">
                            @foreach($this->matches as $match)
                                <li class="flex flex-wrap items-center gap-2" wire:key="match-{{ $match['client']?->id }}-{{ $match['contact']?->id }}">
                                    <span class="min-w-0 flex-1 text-body text-ink">{{ implode(' · ', array_filter([\App\Support\TitleCase::from($match['client']?->name), \App\Support\TitleCase::from($match['contact']?->name)])) }}</span>
                                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" wire:click="link({{ $match['client']?->id ?? 'null' }}, {{ $match['contact']?->id ?? 'null' }})">{{ __('It’s them') }}</button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="ui-card divide-y divide-line">
                    @forelse($lead->items as $item)
                        <div class="px-4 py-3" wire:key="item-{{ $item->id }}">
                            <h3 class="text-row font-semibold text-ink">{{ $item->headline() }}</h3>
                            @if($item->said)<p class="mt-0.5 text-body text-ink-2">“{{ $item->said }}”</p>@endif
                            @if($item->answers)
                                <dl class="mt-1.5 grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,16rem)_minmax(0,1fr)]">
                                    @foreach($item->answers as $answer)
                                        <dt class="text-meta text-ink-3">{{ $answer['label'] }}</dt>
                                        <dd class="whitespace-pre-line text-body text-ink">{{ $answer['value'] }}</dd>
                                    @endforeach
                                </dl>
                            @else
                                <p class="mt-1 text-meta text-ink-3">{{ __('No details given.') }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="px-4 py-3 text-body text-ink-2">{{ $lead->message ? '' : __('No products picked.') }}</p>
                    @endforelse
                    @if($lead->message)
                        <p class="whitespace-pre-line px-4 py-3 text-body text-ink">{{ $lead->message }}</p>
                    @endif
                </div>

                @if($lead->files->isNotEmpty())
                    <div class="ui-card px-4 py-3">
                        <h3 class="ui-section-title">{{ __('Files') }}</h3>
                        <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                            @foreach($lead->files as $file)
                                <li wire:key="file-{{ $file->id }}" class="min-w-0">
                                    @if($file->hasArrived())
                                        <a href="{{ route('leads.files.show', $file) }}" target="_blank" rel="noopener" class="block">
                                            <span class="flex aspect-square items-center justify-center overflow-hidden rounded-control bg-sunken">
                                                @if($file->isImage())
                                                    <img src="{{ route('leads.files.thumbnail', $file) }}" alt="{{ $file->name }}" loading="lazy" class="h-full w-full object-contain">
                                                @else
                                                    <x-lucide-file-text class="h-6 w-6 text-ink-3" aria-hidden="true" />
                                                @endif
                                            </span>
                                        </a>
                                    @else
                                        <span class="flex aspect-square items-center justify-center rounded-control bg-sunken px-2 text-center text-meta text-ink-3">{{ __('On its way from the website') }}</span>
                                    @endif
                                    <span class="mt-1 block truncate text-meta text-ink" title="{{ $file->name }}">{{ $file->name }}</span>
                                    <span class="block truncate text-meta text-ink-3" title="{{ $file->label }}">{{ $file->label }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="ui-card px-4 py-3">
                    <h3 class="ui-section-title">{{ __('History') }}</h3>
                    <form wire:submit="addNote" class="mt-2 flex items-start gap-2">
                        <textarea wire:model="note" rows="1" class="ui-input flex-1" placeholder="{{ __('Write a note') }}" aria-label="{{ __('Write a note') }}"></textarea>
                        <button type="submit" class="ui-btn ui-btn-secondary">{{ __('Add') }}</button>
                    </form>
                    @error('note')<p class="mt-1 text-meta text-danger">{{ $message }}</p>@enderror
                    <ul class="mt-3 space-y-2">
                        @foreach($lead->events as $event)
                            <li wire:key="event-{{ $event->id }}" class="text-body">
                                <span class="font-medium text-ink">{{ $event->type->label() }}</span>
                                <span class="whitespace-pre-line text-ink-2">{{ $event->detail() }}</span>
                                <span class="text-meta text-ink-3">{{ $event->user?->name }} {{ $event->created_at?->diffForHumans() }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if(auth()->user()->canDeleteOrders())
                        <button type="button" wire:click="delete" wire:confirm="{{ __('Delete this lead?') }}" class="ui-btn ui-btn-ghost ui-btn-sm mt-3">{{ __('Delete') }}</button>
                    @endif
                </div>
            </div>
        @else
            <div class="ui-card max-lg:hidden">
                <x-ui.empty icon="mouse-pointer-click" :title="__('Pick a lead')" :description="__('Their products, files and contact details open here.')" />
            </div>
        @endif
    </div>
</div>
