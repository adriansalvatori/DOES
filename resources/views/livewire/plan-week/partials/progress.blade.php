{{--
    Progress beside Plan week for one designer (not shown for Everyone): today, the week against the plan, how much was
    kept on its day, carry-over, promises at risk, a day strip, and the week's tasks by type (tick them here too).
    Variables: $progress (PlanWeekProgress), $scope (the designer's name), $color (designer color, fill + stroke, or
    null), $alertCount. The designer's color is an owner exception (2026-12-12) to "a person's hue only on the avatar".
--}}
@php
    $todayStats = $progress['today'];
    $week = $progress['week'];
    $onTime = $progress['onTime'];
    $headline = $todayStats ?? ['total' => $week['total'], 'done' => $week['done'], 'points' => $week['points'], 'pointsDone' => $week['pointsDone']];
    $percent = $headline['total'] > 0 ? (int) round($headline['done'] / $headline['total'] * 100) : 0;
    $viewer = auth()->user();

    // The designer's identity color: deep shade for lines and bars, the color as set for soft areas.
    $stroke = $color['stroke'] ?? 'var(--color-ink-2)';
    $fill = $color['fill'] ?? 'var(--color-line-strong)';

    // Running totals by day, in a 100 × 60 chart space; points sit in the middle of each day's column.
    $days = $progress['days'];
    $dayCount = count($days);
    $running = [];
    $runningPlanned = 0;
    $runningDone = 0;
    foreach ($days as $day) {
        $runningPlanned += $day['total'];
        $runningDone += $day['done'];
        $running[] = ['planned' => $runningPlanned, 'done' => $runningDone];
    }
    $reached = collect($days)->filter(fn (array $day): bool => $day['isPast'] || $day['isToday'])->keys()->last();
    $yMax = max(1, $runningPlanned, $runningDone);
    $chartX = fn (int $index): float => round(($index + 0.5) / $dayCount * 100, 2);
    $chartY = fn (int $value): float => round(4 + 54 * (1 - $value / $yMax), 2);
    $plannedPoints = collect($running)->map(fn (array $point, int $index): string => $chartX($index).','.$chartY($point['planned']))->implode(' ');
    $doneSoFar = $reached === null ? [] : array_slice($running, 0, $reached + 1);
    $donePoints = collect($doneSoFar)->map(fn (array $point, int $index): string => $chartX($index).','.$chartY($point['done']))->implode(' ');
    $doneArea = $donePoints === '' ? '' : 'M'.$chartX(0).',60 L'.str_replace(' ', ' L', $donePoints).' L'.$chartX($reached).',60 Z';
    $gradientId = 'plan-week-done-'.$this->getId();
    $weekFrom = $progress['days'][0]['date']->toDateString();
    $weekTo = end($progress['days'])['date']->toDateString();
    $shortDate = fn ($date): string => $date->toDateString() >= $weekFrom && $date->toDateString() <= $weekTo ? $date->translatedFormat('D j') : $date->translatedFormat('j M');
@endphp
<div class="flex min-h-0 flex-col">
    <div class="flex items-start gap-2 border-b border-line px-3 py-2">
        <div class="min-w-0 flex-1">
            <p class="text-[11px] text-ink-3">{{ $todayStats ? ucfirst($todayStats['date']->translatedFormat('l j')) : __('This week') }} · {{ $scope }}</p>
            <h2 class="text-body font-semibold text-ink">{{ $todayStats ? __('Today\'s progress') : __('Week progress') }}</h2>
        </div>
        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm ui-btn-icon" x-on:click="toggleProgress()" aria-label="{{ __('Hide') }}" title="{{ __('Hide') }}"><x-lucide-panel-right-close class="h-4 w-4" /></button>
    </div>

    <div class="space-y-2 border-b border-line px-3 py-2.5">
        <div class="flex items-end justify-between gap-2">
            <p class="text-[28px] font-semibold leading-8 tabular-nums text-ink">{{ $percent }}%</p>
            <p class="pb-1 text-meta tabular-nums text-ink-2">{{ __(':done of :total done', ['done' => $headline['done'], 'total' => $headline['total']]) }}</p>
        </div>
        <div class="h-1.5 overflow-hidden rounded-full bg-sunken" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
            <div class="h-full rounded-full" style="width: {{ $percent }}%; background: {{ $stroke }}"></div>
        </div>
        <div class="flex items-center gap-3 text-[11px] tabular-nums text-ink-3">
            <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full" style="background: {{ $stroke }}"></span>{{ __('Done') }} {{ $headline['done'] }}</span>
            <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-line-strong"></span>{{ __('Pending') }} {{ $headline['total'] - $headline['done'] }}</span>
            <span class="ml-auto" title="{{ __('Story points done / planned') }}">{{ $headline['pointsDone'] }}/{{ $headline['points'] }} {{ __('pts') }}</span>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-px border-b border-line bg-line">
        <div class="bg-surface px-3 py-2" title="{{ __('Story points finished this week, against the points planned for it') }}">
            <p class="text-[11px] text-ink-3">{{ __('Week points') }}</p>
            <p class="text-body font-semibold tabular-nums text-ink">{{ $week['pointsDone'] }} <span class="font-normal text-ink-3">/ {{ $week['points'] }}</span></p>
        </div>
        <div class="bg-surface px-3 py-2" title="{{ __('Tasks finished on or before their day, of those whose day has passed or that are done') }}">
            <p class="text-[11px] text-ink-3">{{ __('Plan kept') }}</p>
            @if($onTime)
                @php $kept = (int) round($onTime['kept'] / $onTime['due'] * 100); @endphp
                <p @class(['text-body font-semibold tabular-nums', 'text-ok-ink' => $kept >= 80, 'text-warn' => $kept >= 50 && $kept < 80, 'text-danger' => $kept < 50])>{{ $kept }}% <span class="text-[11px] font-normal text-ink-3">{{ $onTime['kept'] }}/{{ $onTime['due'] }}</span></p>
            @else
                <p class="text-body font-semibold text-ink-3">—</p>
            @endif
        </div>
        <div class="bg-surface px-3 py-2" title="{{ __('Open tasks whose day has passed. They show a red edge.') }}">
            <p class="text-[11px] text-ink-3">{{ __('Carry-over') }}</p>
            <p @class(['text-body font-semibold tabular-nums', 'text-danger' => $progress['carried'] > 0, 'text-ink' => $progress['carried'] === 0])>{{ $progress['carried'] }}</p>
        </div>
        <div class="bg-surface px-3 py-2" title="{{ __('Work orders on this plan promised for a past day or within two working days') }}">
            <p class="text-[11px] text-ink-3">{{ __('Promises at risk') }}</p>
            <p @class(['text-body font-semibold tabular-nums', 'text-danger' => $alertCount > 0, 'text-ink' => $alertCount === 0])>{{ $alertCount }}</p>
        </div>
    </div>

    {{-- Running totals by day: what was planned up to each day (dashed) against what got done (the designer's color). --}}
    <figure class="border-b border-line px-3 pb-2 pt-2.5" x-data="{ hover: null }">
        <figcaption class="flex items-center gap-3 text-[11px] text-ink-3">
            <span class="mr-auto">{{ __('Running total by day') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-3 rounded-full" style="background: {{ $stroke }}"></span>{{ __('Done') }} <span class="font-semibold tabular-nums text-ink">{{ $runningDone }}</span></span>
            <span class="inline-flex items-center gap-1.5"><span class="w-3 border-t-[1.5px] border-dashed border-ink-3"></span>{{ __('Planned') }} <span class="font-semibold tabular-nums text-ink">{{ $runningPlanned }}</span></span>
        </figcaption>

        <div class="relative mt-2 h-16" x-on:mouseleave="hover = null">
            <svg viewBox="0 0 100 60" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible" aria-hidden="true">
                <defs>
                    <linearGradient id="{{ $gradientId }}" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="{{ $fill }}" stop-opacity="0.45" />
                        <stop offset="100%" stop-color="{{ $fill }}" stop-opacity="0" />
                    </linearGradient>
                </defs>
                <line x1="0" x2="100" y1="60" y2="60" stroke="var(--color-line)" stroke-width="1" vector-effect="non-scaling-stroke" />
                <polyline points="{{ $plannedPoints }}" fill="none" stroke="var(--color-ink-3)" stroke-width="1.5" stroke-dasharray="4 3" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" opacity="0.7" />
                @if($donePoints !== '')
                    <path d="{{ $doneArea }}" fill="url(#{{ $gradientId }})" />
                    <polyline points="{{ $donePoints }}" fill="none" stroke="{{ $stroke }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                @endif
            </svg>

            @if($reached !== null)
                <span class="pointer-events-none absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-surface" style="left: {{ $chartX($reached) }}%; top: {{ $chartY($running[$reached]['done']) / 60 * 100 }}%; background: {{ $stroke }}"></span>
            @endif

            {{-- Hover: a crosshair and the day's numbers. --}}
            @foreach($running as $index => $point)
                @php $edge = $index === 0 ? 'translate-x-0' : ($index === $dayCount - 1 ? '-translate-x-full' : '-translate-x-1/2'); @endphp
                <div x-show="hover === {{ $index }}" x-cloak class="pointer-events-none absolute inset-y-0 w-px bg-line-strong" style="left: {{ $chartX($index) }}%"></div>
                <div x-show="hover === {{ $index }}" x-cloak class="pointer-events-none absolute z-10 -top-1 {{ $edge }} -translate-y-full whitespace-nowrap rounded-md border border-line bg-surface px-2 py-1.5 text-[11px] shadow-sm" style="left: {{ $chartX($index) }}%">
                    <p class="font-semibold text-ink">{{ ucfirst($days[$index]['date']->translatedFormat('l j')) }}</p>
                    @if($reached !== null && $index <= $reached)
                        <p class="flex items-center gap-1.5 text-ink-2"><span class="h-0.5 w-2.5 rounded-full" style="background: {{ $stroke }}"></span>{{ __('Done') }} <span class="ml-auto pl-3 font-semibold tabular-nums text-ink">{{ $point['done'] }}</span></p>
                    @endif
                    <p class="flex items-center gap-1.5 text-ink-2"><span class="w-2.5 border-t-[1.5px] border-dashed border-ink-3"></span>{{ __('Planned') }} <span class="ml-auto pl-3 font-semibold tabular-nums text-ink">{{ $point['planned'] }}</span></p>
                    <p class="mt-0.5 text-ink-3">{{ __('That day: :done of :total', ['done' => $days[$index]['done'], 'total' => $days[$index]['total']]) }}</p>
                </div>
            @endforeach
            <div class="absolute inset-0 grid" style="grid-template-columns: repeat({{ $dayCount }}, minmax(0, 1fr))">
                @foreach($running as $index => $point)
                    <div x-on:mouseenter="hover = {{ $index }}"></div>
                @endforeach
            </div>
        </div>

        <div class="mt-1 grid" style="grid-template-columns: repeat({{ $dayCount }}, minmax(0, 1fr))">
            @foreach($days as $day)
                <span @class(['text-center text-[10px] tabular-nums', 'font-bold text-ink' => $day['isToday'], 'text-ink-3' => ! $day['isToday']])>{{ $day['date']->translatedFormat('D j') }}</span>
            @endforeach
        </div>

        <table class="sr-only">
            <caption>{{ __('Running total by day') }}</caption>
            <thead><tr><th scope="col">{{ __('Day') }}</th><th scope="col">{{ __('Done') }}</th><th scope="col">{{ __('Planned') }}</th></tr></thead>
            <tbody>
                @foreach($running as $index => $point)
                    <tr><th scope="row">{{ ucfirst($days[$index]['date']->translatedFormat('l j')) }}</th><td>{{ $point['done'] }}</td><td>{{ $point['planned'] }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <p class="mt-2 flex items-center gap-1.5 text-[11px] text-ink-3"><span class="h-3 w-0.5 shrink-0 rounded-full bg-danger"></span>{{ __('Red edge: the card\'s day passed and it is not done.') }}</p>
    </figure>

    <div class="py-1">
        <p class="ui-section-title px-3 pb-1 pt-1.5">{{ __('By type') }}</p>
        @forelse($progress['groups'] as $index => $group)
            <div x-data="{ open: {{ $index === 0 ? 'true' : 'false' }} }" wire:key="type-{{ md5($group['label']) }}" class="border-t border-line first:border-t-0">
                <button type="button" class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-sunken" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="min-w-0 flex-1"><x-ui.task-pill :audience="$group['audience']">{{ $group['label'] }}</x-ui.task-pill></span>
                    @if($group['open']->isNotEmpty())
                        <span class="shrink-0 rounded-full bg-warn-soft px-1.5 text-[11px] font-medium tabular-nums text-warn">{{ trans_choice('{1} 1 pending|[2,*] :count pending', $group['open']->count(), ['count' => $group['open']->count()]) }}</span>
                    @else
                        <span class="shrink-0 text-[11px] text-ok-ink">{{ __('All done') }}</span>
                    @endif
                    <x-lucide-chevron-down class="h-3.5 w-3.5 shrink-0 text-ink-3 transition-transform" x-bind:class="open && 'rotate-180'" aria-hidden="true" />
                </button>
                <ul x-show="open" x-cloak class="pb-1">
                    @foreach($group['open']->concat($group['done']) as $task)
                        @php
                            $deliverable = $task->deliverable;
                            $done = $task->isDone();
                            $ownerId = $task->assignee_user_id ?? $deliverable?->assignee_id;
                            $mayTick = $this->canEdit || ($viewer->designs() && $ownerId === $viewer->getKey());
                            $late = ! $done && $task->scheduled_date->toDateString() < now()->toDateString();
                            $client = $deliverable !== null ? \App\Support\TitleCase::from($deliverable->workOrder?->displayName() ?: $deliverable->company_name) : '';
                        @endphp
                        <li wire:key="type-task-{{ $task->id }}-{{ $done ? 'd' : 'o' }}" class="flex items-start gap-2 px-3 py-1 hover:bg-sunken">
                            @if($mayTick)
                                <input type="checkbox" class="ui-check mt-0.5" @checked($done) aria-label="{{ __('Done') }}: {{ $task->title }}"
                                       x-on:change="$wire.toggleTask({{ $task->id }})">
                            @elseif($done)
                                <x-lucide-check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-ok-ink" aria-hidden="true" />
                            @else
                                <span class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded border border-line-strong"></span>
                            @endif
                            <div @if($deliverable !== null) role="button" tabindex="0" x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })" x-on:keydown.enter.prevent="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })" @endif @class(['min-w-0 flex-1', 'cursor-pointer' => $deliverable !== null, 'opacity-60' => $done])>
                                <p @class(['truncate text-meta font-medium', 'text-ink' => ! $done, 'ui-done line-through' => $done]) title="{{ $task->title }}">{{ $client ?: $task->title }}</p>
                                @if($deliverable !== null)
                                    <p class="truncate text-[11px] text-ink-3" title="{{ $deliverable->task_name }}">{{ $deliverable->task_name }}</p>
                                @else
                                    <p class="truncate text-[11px] text-amber-800">{{ __('Quick note') }}</p>
                                @endif
                            </div>
                            <span @class(['shrink-0 pt-0.5 text-[11px] tabular-nums', 'font-semibold text-danger' => $late, 'text-ink-3' => ! $late])>{{ $shortDate($task->scheduled_date) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="px-3 py-3 text-meta text-ink-3">{{ __('No tasks planned this week.') }}</p>
        @endforelse
    </div>
</div>
