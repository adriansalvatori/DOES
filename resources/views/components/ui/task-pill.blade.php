{{--
    The task itself, as a pill colored by who it is for: client (sky), reviewer (purple), production (pink); plain
    design work stays neutral. Owner exception to "color = health only" (2026-12-12): a squarer shape than status tags
    and none of the health hues, so it never reads as late, waiting or done. `done` strikes the title through (the
    Week planner's ticked tasks; the card around it does the dimming).
    Usage: <x-ui.task-pill :audience="$audience" :done="$done">{{ $task->title }}</x-ui.task-pill>
--}}
@props([
    'audience' => \App\Domain\Delivery\Enums\TaskAudience::DESIGN,
    'done' => false,
])

@php
    $audience = $audience instanceof \App\Domain\Delivery\Enums\TaskAudience ? $audience : (\App\Domain\Delivery\Enums\TaskAudience::tryFrom((string) $audience) ?? \App\Domain\Delivery\Enums\TaskAudience::DESIGN);
    $style = match ($audience) {
        \App\Domain\Delivery\Enums\TaskAudience::CLIENT => 'bg-task-client border-task-client-line text-task-client-ink',
        \App\Domain\Delivery\Enums\TaskAudience::REVIEWER => 'bg-task-reviewer border-task-reviewer-line text-task-reviewer-ink',
        \App\Domain\Delivery\Enums\TaskAudience::PRODUCTION => 'bg-task-production border-task-production-line text-task-production-ink',
        default => 'bg-surface border-line-strong text-ink',
    };
    $dot = match ($audience) {
        \App\Domain\Delivery\Enums\TaskAudience::CLIENT => 'bg-task-client-ink',
        \App\Domain\Delivery\Enums\TaskAudience::REVIEWER => 'bg-task-reviewer-ink',
        \App\Domain\Delivery\Enums\TaskAudience::PRODUCTION => 'bg-task-production-ink',
        default => 'bg-ink-3',
    };
@endphp
<span {{ $attributes->class(['inline-flex min-w-0 max-w-full items-center gap-1 rounded border px-1.5 py-px text-[11px] font-semibold leading-4', $style]) }} title="{{ $audience->label() }}">
    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
    <span @class(['truncate', 'line-through' => $done])>{{ $slot }}</span>
</span>
