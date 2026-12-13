{{--
    Progress beside Plan week, for the people shown: today, the week against the plan, how much was kept on its day,
    carry-over, promises at risk, a day strip, and the week's tasks by type (tick them here too).
    Variables: $progress (PlanWeekProgress), $scope (person name or null for everyone), $alertCount.
--}}
@php
    $todayStats = $progress['today'];
    $week = $progress['week'];
    $onTime = $progress['onTime'];
    $headline = $todayStats ?? ['total' => $week['total'], 'done' => $week['done'], 'points' => $week['points'], 'pointsDone' => $week['pointsDone']];
    $percent = $headline['total'] > 0 ? (int) round($headline['done'] / $headline['total'] * 100) : 0;
    $maxDay = max(1, collect($progress['days'])->max('total'));
    $viewer = auth()->user();
    $showPeople = $scope === null;
    $weekFrom = $progress['days'][0]['date']->toDateString();
    $weekTo = end($progress['days'])['date']->toDateString();
    $shortDate = fn ($date): string => $date->toDateString() >= $weekFrom && $date->toDateString() <= $weekTo ? $date->translatedFormat('D j') : $date->translatedFormat('j M');
@endphp
<div class="flex min-h-0 flex-col">
    <div class="flex items-start gap-2 border-b border-line px-3 py-2">
        <div class="min-w-0 flex-1">
            <p class="text-[11px] text-ink-3">{{ $todayStats ? ucfirst($todayStats['date']->translatedFormat('l j')) : __('This week') }} · {{ $scope ?? __('Everyone') }}</p>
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
            <div class="h-full rounded-full bg-ok" style="width: {{ $percent }}%"></div>
        </div>
        <div class="flex items-center gap-3 text-[11px] tabular-nums text-ink-3">
            <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ok"></span>{{ __('Done') }} {{ $headline['done'] }}</span>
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
                <p @class(['text-body font-semibold tabular-nums', 'text-ok' => $kept >= 80, 'text-warn' => $kept >= 50 && $kept < 80, 'text-danger' => $kept < 50])>{{ $kept }}% <span class="text-[11px] font-normal text-ink-3">{{ $onTime['kept'] }}/{{ $onTime['due'] }}</span></p>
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

    <div class="border-b border-line px-3 py-2">
        <div class="grid grid-cols-5 items-end gap-1.5">
            @foreach($progress['days'] as $day)
                @php $donePart = $day['total'] > 0 ? $day['done'] / $day['total'] * 100 : 0; @endphp
                <div class="flex flex-col items-center gap-1" title="{{ ucfirst($day['date']->translatedFormat('l j')) }}: {{ __(':done of :total done', ['done' => $day['done'], 'total' => $day['total']]) }}">
                    <div class="flex h-10 w-full items-end">
                        <div @class(['relative w-full overflow-hidden rounded-sm', 'bg-sunken' => $day['total'] > 0]) style="height: {{ $day['total'] > 0 ? max(8, (int) round($day['total'] / $maxDay * 100)) : 0 }}%">
                            <div @class(['absolute inset-x-0 bottom-0', 'bg-ok' => ! $day['isPast'] || $day['done'] === $day['total'], 'bg-ok/70' => $day['isPast'] && $day['done'] < $day['total']]) style="height: {{ $donePart }}%"></div>
                        </div>
                    </div>
                    <span @class(['text-[10px] tabular-nums', 'font-bold text-ink' => $day['isToday'], 'text-ink-3' => ! $day['isToday']])>{{ $day['date']->translatedFormat('D j') }}</span>
                </div>
            @endforeach
        </div>
        <p class="mt-2 flex items-center gap-1.5 text-[11px] text-ink-3"><span class="h-3 w-0.5 shrink-0 rounded-full bg-danger"></span>{{ __('Red edge: the card\'s day passed and it is not done.') }}</p>
    </div>

    <div class="py-1">
        <p class="ui-section-title px-3 pb-1 pt-1.5">{{ __('By type') }}</p>
        @forelse($progress['groups'] as $index => $group)
            <div x-data="{ open: {{ $index === 0 ? 'true' : 'false' }} }" wire:key="type-{{ md5($group['label']) }}" class="border-t border-line first:border-t-0">
                <button type="button" class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-sunken" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="min-w-0 flex-1"><x-ui.task-pill :audience="$group['audience']">{{ $group['label'] }}</x-ui.task-pill></span>
                    @if($group['open']->isNotEmpty())
                        <span class="shrink-0 rounded-full bg-warn-soft px-1.5 text-[11px] font-medium tabular-nums text-warn">{{ trans_choice('{1} 1 pending|[2,*] :count pending', $group['open']->count(), ['count' => $group['open']->count()]) }}</span>
                    @else
                        <span class="shrink-0 text-[11px] text-ok">{{ __('All done') }}</span>
                    @endif
                    <x-lucide-chevron-down class="h-3.5 w-3.5 shrink-0 text-ink-3 transition-transform" x-bind:class="open && 'rotate-180'" aria-hidden="true" />
                </button>
                <ul x-show="open" x-cloak class="pb-1">
                    @foreach($group['open']->concat($group['done']) as $task)
                        @php
                            $deliverable = $task->deliverable;
                            $done = $task->isDone();
                            $ownerId = $task->assignee_user_id ?? $deliverable->assignee_id;
                            $mayTick = $this->canEdit || ($viewer->designs() && $ownerId === $viewer->getKey());
                            $late = ! $done && $task->scheduled_date->toDateString() < now()->toDateString();
                            $client = \App\Support\TitleCase::from($deliverable->workOrder?->displayName() ?: $deliverable->company_name);
                        @endphp
                        <li wire:key="type-task-{{ $task->id }}-{{ $done ? 'd' : 'o' }}" class="flex items-start gap-2 px-3 py-1 hover:bg-sunken">
                            @if($mayTick)
                                <input type="checkbox" class="mt-0.5 shrink-0 cursor-pointer rounded border-line-strong" @checked($done) aria-label="{{ __('Done') }}: {{ $task->title }}"
                                       x-on:change="$wire.toggleTask({{ $task->id }})">
                            @elseif($done)
                                <x-lucide-check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-ok" aria-hidden="true" />
                            @else
                                <span class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded border border-line-strong"></span>
                            @endif
                            <div role="button" tabindex="0" @class(['min-w-0 flex-1 cursor-pointer', 'opacity-60' => $done])
                                 x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })"
                                 x-on:keydown.enter.prevent="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })">
                                <p @class(['truncate text-meta font-medium', 'text-ink' => ! $done, 'ui-done' => $done]) title="{{ $task->title }}">{{ $client ?: $task->title }}</p>
                                <p class="truncate text-[11px] text-ink-3" title="{{ $deliverable->task_name }}">{{ $deliverable->task_name }}</p>
                            </div>
                            <span class="flex shrink-0 items-center gap-1 pt-0.5">
                                @if($showPeople && ($task->assignee ?? $deliverable->assignee))
                                    <x-ui.person :person="$task->assignee ?? $deliverable->assignee" size="sm" />
                                @endif
                                <span @class(['text-[11px] tabular-nums', 'font-semibold text-danger' => $late, 'text-ink-3' => ! $late])>{{ $shortDate($task->scheduled_date) }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="px-3 py-3 text-meta text-ink-3">{{ __('No tasks planned this week.') }}</p>
        @endforelse
    </div>
</div>
