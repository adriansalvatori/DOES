@php
    $desk = $this->desk;
    $resolver = collect($desk['resolver']);
    $toResolve = $resolver->sum(fn ($group) => count($group->items));
    $handoverTotal = $desk['handovers']->flatten(1)->count();
@endphp
<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <x-today.stat :label="__('To resolve')" :value="$toResolve" :tone="$toResolve > 0 ? 'warn' : 'ok'" :hint="__('blocks and holds')" :href="route('resolver')" />
        <x-today.stat :label="__('Follow-ups due')" :value="$desk['followUps']->count()" :tone="$desk['followUps']->isNotEmpty() ? 'warn' : 'ok'" :hint="__('emails to clients')" />
        <x-today.stat :label="__('With the client')" :value="$desk['clientWaiting']->count()" :hint="__('waiting for approval')" />
        <x-today.stat :label="__('Hand-overs')" :value="$handoverTotal" :hint="__('ready to deliver')" />
        <x-today.stat :label="__('New in intake')" :value="$desk['intake']->count()" :hint="__('to set up')" />
    </div>

    <div class="grid gap-3 lg:grid-cols-2">
        <x-today.panel :title="__('To resolve')" :count="$toResolve" icon="life-buoy" :href="route('resolver')" :link-label="__('Resolver')">
            @if($resolver->isEmpty())
                <x-ui.empty icon="check-circle-2" :title="__('Nothing blocked')" :description="__('Everything is moving.')" />
            @else
                <ul class="divide-y divide-line">
                    @foreach($resolver->take(10) as $group)
                        <li wire:key="cs-{{ $group->workOrder->id }}" class="hover:bg-sunken">
                            <a href="{{ route('resolver') }}" wire:navigate class="flex min-w-0 items-center gap-2 px-3 py-1.5">
                                <x-ui.tag :tone="$group->oldestAgeInDays >= 7 ? 'danger' : ($group->oldestAgeInDays >= 3 ? 'warn' : 'neutral')" class="shrink-0 tabular-nums">{{ __(':days d', ['days' => $group->oldestAgeInDays]) }}</x-ui.tag>
                                @if($group->workOrder->number)<x-wo-badge :number="$group->workOrder->number" class="px-1! py-0! text-[10px]!" />@endif
                                <span class="min-w-0 flex-1 truncate text-body font-medium text-ink">{{ \App\Support\TitleCase::from($group->workOrder->displayName() ?: $group->items[0]->deliverable->company_name) }}</span>
                                <span class="shrink-0 text-meta text-ink-3">{{ trans_choice('{1} :count item|[2,*] :count items', count($group->items)) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>

        <x-today.panel :title="__('Follow-ups due')" :count="$desk['followUps']->count()" icon="mail" :count-tone="$desk['followUps']->isNotEmpty() ? 'warn' : 'neutral'">
            @if($desk['followUps']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('No follow-ups due.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($desk['followUps'] as $alert)
                        <x-today.item :deliverable="$alert->deliverable" wire:key="csalert-{{ $alert->id }}">
                            <x-slot:aside>
                                <x-ui.tag tone="warn">{{ $alert->kind->label() }}</x-ui.tag>
                                @unless($readOnly)
                                    <button type="button" wire:click="resolveAlert({{ $alert->id }})" class="ui-btn ui-btn-secondary ui-btn-sm">{{ __('Done') }}</button>
                                @endunless
                            </x-slot:aside>
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>
    </div>

    <div class="grid gap-3 lg:grid-cols-3">
        <x-today.panel :title="__('With the client')" :count="$desk['clientWaiting']->count()" icon="hourglass">
            @if($desk['clientWaiting']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('No approvals pending.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($desk['clientWaiting'] as $deliverable)
                        @php($waited = (int) $desk['since'][$deliverable->id]->diffInDays(now()))
                        <x-today.item :deliverable="$deliverable" wire:key="cw-{{ $deliverable->id }}">
                            <x-slot:aside><span @class(['text-meta tabular-nums', 'font-semibold text-danger' => $waited >= 7, 'text-warn' => $waited >= 3 && $waited < 7, 'text-ink-3' => $waited < 3])>{{ __(':days d', ['days' => $waited]) }}</span></x-slot:aside>
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>

        <x-today.panel :title="__('Hand-overs')" :count="$handoverTotal" icon="truck">
            @if($desk['handovers']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('Nothing ready to hand over.') }}</p>
            @else
                <div class="divide-y divide-line">
                    @foreach($desk['handovers'] as $method => $items)
                        <div wire:key="ho-{{ $method }}">
                            <p class="px-3 pt-2 text-[11px] font-semibold uppercase tracking-wide text-ink-3">{{ \App\Domain\Delivery\Enums\FulfillmentMethod::tryFrom($method)?->label() ?? __('No method yet') }} · {{ $items->count() }}</p>
                            <ul class="pb-1">
                                @foreach($items->take(6) as $deliverable)
                                    <x-today.item :deliverable="$deliverable" wire:key="hoi-{{ $deliverable->id }}" />
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-today.panel>

        <x-today.panel :title="__('New in intake')" :count="$desk['intake']->count()" icon="sparkles" :href="route('work-orders.index')" :link-label="__('Work orders')">
            @if($desk['intake']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('Nothing new to set up.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($desk['intake'] as $deliverable)
                        <x-today.item :deliverable="$deliverable" wire:key="in-{{ $deliverable->id }}">
                            <x-slot:aside><span class="text-meta text-ink-3">{{ $deliverable->created_at?->diffForHumans(short: true) }}</span></x-slot:aside>
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>
    </div>
</div>
