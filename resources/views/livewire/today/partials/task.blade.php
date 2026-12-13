{{--
    A task line on a designer's Today: tick to finish, click to open its deliverable.
    Variables: $task, $readOnly, optional $from (carried over from this date).
--}}
@php
    $deliverable = $task->deliverable;
    $workOrder = $deliverable->workOrder;
    $done = $task->isDone();
    $company = \App\Support\TitleCase::from($workOrder?->displayName() ?: $deliverable->company_name);
    $location = \App\Support\TitleCase::from($workOrder?->clientLocation?->name);
    $health = \App\Application\Delivery\Data\PromiseHealth::for($workOrder?->promised_date, ! $done, now());
@endphp
<li wire:key="task-{{ $task->id }}-{{ $done ? 'd' : 'o' }}" @class(['flex min-w-0 items-start gap-2.5 px-3 py-2 hover:bg-sunken', 'bg-canvas' => $done])>
    <input type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-line-strong disabled:cursor-default" @checked($done) @disabled($readOnly)
           wire:click="toggleTask({{ $task->id }})" aria-label="{{ __('Done') }}: {{ $task->title }}">
    {{-- A div, not a button: the WO tag inside is a button of its own (click to copy). --}}
    <div role="button" tabindex="0" class="min-w-0 flex-1 cursor-pointer text-left"
         x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })"
         x-on:keydown.enter.prevent="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })">
        <span @class(['block truncate text-body font-semibold leading-5', 'text-ink' => ! $done, 'ui-done' => $done])>{{ $task->title }}</span>
        <span class="mt-0.5 flex min-w-0 items-center gap-1.5 text-meta text-ink-2">
            @if($workOrder?->number)<x-wo-badge :number="$workOrder->number" class="px-1! py-0! text-[10px]!" />@endif
            <span class="max-w-[40%] shrink-0 truncate font-medium">{{ $company ?: '—' }}</span>
            @if(filled($location))<x-orders.location :location="$location" class="hidden max-w-[30%] truncate text-[11px]! lg:inline-flex" />@endif
            <span class="min-w-0 truncate text-ink-3">{{ $deliverable->task_name }}</span>
        </span>
    </div>
    <span class="flex shrink-0 flex-wrap items-center justify-end gap-1">
        @isset($from)
            <x-ui.tag tone="warn" title="{{ __('Not finished on :date', ['date' => $from->translatedFormat('j M')]) }}">{{ $from->translatedFormat('D j') }}</x-ui.tag>
        @endisset
        @if($deliverable->hasFlag(\App\Domain\Delivery\Enums\DeliverableFlag::URGENT))
            <x-ui.tag tone="danger">{{ __('Urgent') }}</x-ui.tag>
        @endif
        @if(in_array($health, [\App\Application\Delivery\Data\PromiseHealth::OVERDUE, \App\Application\Delivery\Data\PromiseHealth::DUE_SOON], true))
            <x-ui.tag :tone="$health === \App\Application\Delivery\Data\PromiseHealth::OVERDUE ? 'danger' : 'warn'" title="{{ __('Promised date') }}">{{ $workOrder->promised_date->translatedFormat('j M') }}</x-ui.tag>
        @endif
        @if($deliverable->openBlock)<x-ui.tag tone="warn">{{ __('Blocked') }}</x-ui.tag>@endif
        @if($task->points)<span class="rounded bg-sunken px-1.5 text-[11px] font-semibold tabular-nums text-ink-2" title="{{ __('Story points') }}">{{ $task->points }}</span>@endif
    </span>
</li>
