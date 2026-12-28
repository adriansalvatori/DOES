@php($desk = $this->desk)
<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <x-today.stat :label="__('New leads')" :value="$desk['newLeads']" :tone="$desk['newLeads'] > 0 ? 'warn' : 'ok'" :hint="__('waiting for a first answer')" :href="route('leads', ['tab' => 'new'])" />
        <x-today.stat :label="__('New this week')" :value="$desk['newThisWeek']->count()" :hint="__('work orders created')" :href="route('work-orders.index')" />
        <x-today.stat :label="__('To invoice')" :value="$desk['toInvoiceTotal']" :tone="$desk['toInvoiceTotal'] > 0 ? 'warn' : 'ok'" :hint="__('finished, estimate not invoiced')" :href="route('overview', ['tab' => 'done', 'review' => 'NONE'])" />
        <x-today.stat :label="__('Clients with open work')" :value="$desk['topClients']->count()" :hint="__('top clients by open work orders')" />
    </div>

    <div class="grid gap-3 lg:grid-cols-3">
        @foreach([
            [__('New this week'), $desk['newThisWeek'], 'sparkles', route('work-orders.index')],
            [__('To invoice'), $desk['toInvoice'], 'receipt', route('overview', ['tab' => 'done', 'review' => 'NONE'])],
        ] as [$title, $workOrders, $icon, $href])
            <x-today.panel :title="$title" :count="$workOrders->count()" :icon="$icon" :href="$href">
                @if($workOrders->isEmpty())
                    <p class="px-3 py-3 text-meta text-ink-3">{{ __('None.') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach($workOrders as $workOrder)
                            <li wire:key="sales-{{ $icon }}-{{ $workOrder->id }}" class="hover:bg-sunken">
                                <a href="{{ route('work-orders.show', $workOrder) }}" wire:navigate class="flex min-w-0 items-center gap-2 px-3 py-1.5">
                                    @if($workOrder->number)<x-wo-badge :number="$workOrder->number" class="px-1! py-0! text-[10px]!" />@endif
                                    <span class="max-w-[45%] shrink-0 truncate text-body font-medium text-ink">{{ \App\Support\TitleCase::from($workOrder->displayName()) ?: '—' }}</span>
                                    <span class="min-w-0 flex-1 truncate text-body text-ink-2">{{ $workOrder->description }}</span>
                                    @if($workOrder->estimate_invoice_number)<span class="shrink-0 text-meta text-ink-3">{{ $workOrder->estimate_invoice_number }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-today.panel>
        @endforeach

        <x-today.panel :title="__('Clients with open work')" icon="building-2" :href="route('clients')" :link-label="__('Companies')">
            @if($desk['topClients']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('None.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($desk['topClients'] as $client)
                        <li wire:key="client-{{ $client->id }}" class="flex min-w-0 items-center gap-2 px-3 py-1.5">
                            <span class="min-w-0 flex-1 truncate text-body font-medium text-ink">{{ \App\Support\TitleCase::from($client->name) }}</span>
                            <span class="shrink-0 text-meta tabular-nums text-ink-2">{{ trans_choice('{1} 1 open|[2,*] :count open', $client->total, ['count' => $client->total]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>
    </div>
</div>
