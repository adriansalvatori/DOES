{{--
    A task, read like a to-do line: tick to finish, click to open its deliverable, ⌘/Shift-click to select, drag to move.
    Line 1 is the context (WO, client, location, piece; the last two only when the card is wide enough). Line 2 is the
    assignment as a pill colored by who it is for, then health tags (promise, urgent, blocked) and points.
    A red left edge means its day passed and it is not done. Ticked tasks keep their place, dimmed and struck through
    (Adrian, 2026-12-12: the Week planner reads as a to-do list; elsewhere done work is only dimmed).
--}}
@php
    $deliverable = $task->deliverable;
    $isNote = $deliverable === null;
    $workOrder = $deliverable?->workOrder;
    $done = $task->isDone();
    $client = $isNote ? '' : \App\Support\TitleCase::from($workOrder?->displayName() ?: $deliverable->company_name);
    $location = \App\Support\TitleCase::from($workOrder?->clientLocation?->name);
    $health = $isNote ? null : \App\Application\Delivery\Data\PromiseHealth::for($workOrder?->promised_date, ! $done && ! $deliverable->status?->isClosed(), now());
    $atRisk = in_array($health, [\App\Application\Delivery\Data\PromiseHealth::OVERDUE, \App\Application\Delivery\Data\PromiseHealth::DUE_SOON], true);
    $isCarried = in_array($task->id, $carried, true);
    $isLate = ! $done && ! $isCarried && $task->scheduled_date !== null && $task->scheduled_date->toDateString() < $today;
    $haystack = mb_strtolower(implode(' ', [$workOrder?->number, $client, $deliverable?->task_name, $task->title]));
    $dim = $term !== '' && ! str_contains($haystack, $term);
    $audience = app(\App\Domain\Delivery\Support\TaskTypes::class)->audienceOf($task);
@endphp
<div wire:key="task-{{ $task->id }}" data-task-id="{{ $task->id }}"
     @if($isNote && ! $done) data-quick-note="{{ $task->id }}" @endif
     @if($editable) data-editable draggable="true" x-on:dragstart="startTasks($event, {{ $task->id }})" @endif
     @if(! $isNote)
         x-on:click="cardClick($event, {{ $task->id }}, {{ $deliverable->id }})"
         x-on:keydown.enter="cardClick($event, {{ $task->id }}, {{ $deliverable->id }})"
     @endif
     x-bind:class="isSelected({{ $task->id }}) && 'ring-2 ring-ink border-ink!'"
     role="button" tabindex="0"
     @if($isCarried || $isLate) title="{{ __('Planned for :date and not done yet', ['date' => $task->scheduled_date->translatedFormat('l j')]) }}" @endif
     @class([
         '@container group/card relative rounded-control border px-2 py-1.5 text-left transition-shadow',
         'border-amber-200 bg-amber-50 hover:border-amber-300 hover:shadow-xs' => $isNote && ! $done,
         'border-line bg-surface hover:border-line-strong hover:shadow-xs' => ! $isNote && ! $done,
         'border-line/60 bg-transparent' => $done,
         'border-l-2 border-l-danger' => $isLate || $isCarried,
         'cursor-grab active:cursor-grabbing' => $editable,
         'cursor-pointer' => ! $editable,
         'opacity-35' => $dim,
     ])>
    <div class="flex items-start gap-2">
        @if($editable)
            @if($isNote && ! $done)
                <input type="checkbox" class="ui-check mt-px" aria-label="{{ __('Done') }}: {{ $task->title }}"
                       x-on:click.stop="$event.preventDefault(); $wire.openNoteAssociation({{ $task->id }})">
            @else
                <input type="checkbox" class="ui-check mt-px" aria-label="{{ __('Done') }}: {{ $task->title }}" @checked($done)
                       x-on:click.stop x-on:change="$wire.toggleTask({{ $task->id }})">
            @endif
        @elseif($done)
            <x-lucide-check class="mt-px h-3.5 w-3.5 shrink-0 text-ok-ink" aria-label="{{ __('Done') }}" />
        @endif
        <div @class(['min-w-0 flex-1', 'opacity-35' => $done])>
            @if($isNote)
                <div class="flex items-center gap-1 text-[10px] font-medium uppercase tracking-wide text-amber-800">
                    <span>{{ __('Quick note') }}</span>
                </div>
                <p @class(['mt-0.5 text-meta font-medium text-ink break-words', 'line-through decoration-ink-2' => $done])>{{ $task->title }}</p>
            @else
                <div class="flex min-w-0 items-center gap-1 text-[11px] leading-4">
                    @if($workOrder?->number || $deliverable->wo_number)
                        <x-wo-badge :number="$workOrder?->number ?: $deliverable->wo_number" class="px-1! py-0! text-[10px]!" />
                    @endif
                    <span @class(['min-w-0 shrink truncate font-semibold text-ink', 'line-through decoration-ink-2' => $done]) title="{{ $client }}">{{ $client ?: '—' }}</span>
                    @if(filled($location))
                        <x-orders.location :location="$location" class="hidden min-w-0 max-w-[35%] shrink-[2] truncate text-[11px]! @2xs:inline-flex" />
                    @endif
                    <span class="hidden min-w-0 shrink-[3] truncate text-ink-3 @xs:inline" title="{{ $deliverable->task_name }}">· {{ $deliverable->task_name }}</span>
                    @if($task->points)
                        <span class="ml-auto shrink-0 rounded bg-sunken px-1 text-[10px] font-semibold tabular-nums text-ink-2" title="{{ __('Story points') }}">{{ $task->points }}</span>
                    @endif
                </div>
                <div class="mt-1 flex min-w-0 flex-wrap items-center gap-1">
                    <x-ui.task-pill :audience="$audience" :done="$done" class="max-w-full">{{ $task->title }}</x-ui.task-pill>
                    @if(! $done)
                        <x-board.priority :priority="$deliverable->priority" class="[&_svg]:h-3.5 [&_svg]:w-3.5" />
                        @if($deliverable->hasFlag(\App\Domain\Delivery\Enums\DeliverableFlag::URGENT))
                            <x-ui.tag tone="danger" class="h-4.5! px-1.5! text-[10px]!">{{ __('Urgent') }}</x-ui.tag>
                        @endif
                        @if($atRisk)
                            <x-ui.tag :tone="$health === \App\Application\Delivery\Data\PromiseHealth::OVERDUE ? 'danger' : 'warn'" class="h-4.5! px-1.5! text-[10px]!" title="{{ __('Promised date') }}">{{ $workOrder->promised_date->translatedFormat('j M') }}</x-ui.tag>
                        @endif
                        @if($deliverable->openBlock)
                            <x-ui.tag tone="warn" class="h-4.5! px-1.5! text-[10px]!">{{ __('Blocked') }}</x-ui.tag>
                        @endif
                        @if($deliverable->openHold)
                            <x-ui.tag tone="info" class="h-4.5! px-1.5! text-[10px]!">{{ __('On hold') }}</x-ui.tag>
                        @endif
                        @if($isCarried)
                            <x-ui.tag class="h-4.5! px-1.5! text-[10px]!" title="{{ __('Not finished on :date', ['date' => $task->scheduled_date->translatedFormat('j M')]) }}">{{ __('Carry-over') }}</x-ui.tag>
                        @endif
                    @endif
                </div>
            @endif
        </div>
        @if($editable)
            <button type="button" class="absolute right-0.5 top-0.5 hidden rounded bg-surface p-0.5 text-ink-3 hover:bg-sunken hover:text-ink group-hover/card:block"
                    x-on:click.stop="$wire.unscheduleTask({{ $task->id }})" aria-label="{{ __('Remove from the plan') }}" title="{{ __('Remove from the plan') }}">
                <x-lucide-x class="h-3 w-3" />
            </button>
        @endif
    </div>
</div>
