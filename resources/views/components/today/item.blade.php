{{--
    One dense line about a deliverable in a Today panel: WO tag, client with its location, the piece. Clicking opens
    the deliverable panel. Slots: lead (before the WO tag, e.g. a checkbox) and aside (right side: tags, people, days).
    Usage: <x-today.item :deliverable="$deliverable"><x-slot:aside>…</x-slot:aside></x-today.item>
--}}
@props(['deliverable'])

@php
    $workOrder = $deliverable->workOrder;
    $company = \App\Support\TitleCase::from($workOrder?->displayName() ?: $deliverable->company_name);
    $location = \App\Support\TitleCase::from($workOrder?->clientLocation?->name);
@endphp
<li {{ $attributes->class('flex min-w-0 items-center gap-2 px-3 py-1.5 hover:bg-sunken') }}>
    {{ $lead ?? '' }}
    {{-- A div, not a button: the WO tag inside is a button of its own (click to copy). --}}
    <div role="button" tabindex="0" class="flex min-w-0 flex-1 cursor-pointer items-center gap-1.5 text-left"
         x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })"
         x-on:keydown.enter.prevent="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })">
        @if($workOrder?->number)<x-wo-badge :number="$workOrder->number" class="px-1! py-0! text-[10px]!" />@endif
        <span class="max-w-[40%] shrink-0 truncate text-body font-medium text-ink">{{ $company ?: '—' }}</span>
        @if(filled($location))<x-orders.location :location="$location" class="hidden max-w-[25%] shrink truncate text-[11px]! xl:inline-flex" />@endif
        <span class="min-w-0 truncate text-body text-ink-2">{{ $deliverable->task_name }}</span>
    </div>
    @isset($aside)
        <span class="flex shrink-0 items-center gap-1.5">{{ $aside }}</span>
    @endisset
</li>
