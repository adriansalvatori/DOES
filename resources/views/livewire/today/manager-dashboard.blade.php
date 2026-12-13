@php
    $board = $this->board;
    $decisions = $board['decisions'];
    $pulse = $board['pulse'];
    $pipeline = $board['pipeline'];
    $areas = collect(\App\Domain\Delivery\Enums\Area::cases())->mapWithKeys(fn ($area) => [$area->value => collect(\App\Domain\Delivery\Enums\DeliverableStatus::inArea($area))->reject(fn ($status) => $status === \App\Domain\Delivery\Enums\DeliverableStatus::DONE)->values()]);
    $maxStatus = max(1, ...array_values($pipeline));
    $days = fn ($deliverable) => (int) ($decisions['since'][$deliverable->id] ?? now())->diffInDays(now());
@endphp
<div class="space-y-3">
    <div @class(['grid grid-cols-2 gap-3 md:grid-cols-3', 'xl:grid-cols-6' => $pulse, 'xl:grid-cols-5' => ! $pulse])>
        <x-today.stat :label="__('Promises at risk')" :value="$board['promises']['total']" :tone="$board['promises']['total'] > 0 ? 'danger' : 'ok'" :hint="__('due within 2 working days')" :href="route('overview', ['due' => 1])" />
        <x-today.stat :label="__('To plan')" :value="$board['toPlan']['total']" :tone="$board['toPlan']['total'] > 0 ? 'warn' : 'ok'" :hint="__('ready, without a day')" :href="route('plan-week')" />
        <x-today.stat :label="__('Blocked')" :value="$decisions['blockedTotal']" :tone="$decisions['blockedTotal'] > 0 ? 'warn' : 'ok'" :hint="__(':count on hold', ['count' => $decisions['onHoldTotal']])" :href="route('resolver')" />
        <x-today.stat :label="__('In internal review')" :value="$decisions['internalReviewTotal']" :hint="__('waiting on the reviewer')" />
        <x-today.stat :label="__('With the client')" :value="$decisions['clientWaitingTotal']" :hint="__('waiting for approval')" />
        @if($pulse)
            @php($delta = $pulse['createdThisWeek'] - $pulse['createdLastWeek'])
            <x-today.stat :label="__('New work orders')" :value="$pulse['createdThisWeek']" :hint="__(':delta vs last week', ['delta' => ($delta >= 0 ? '+' : '').$delta])" />
        @endif
    </div>

    <div class="grid gap-3 lg:grid-cols-12">
        <div class="flex min-w-0 flex-col gap-3 lg:col-span-7">
        <x-today.panel :title="__('Team today')" icon="users" :href="route('plan-week')" :link-label="__('Week planner')">
            <table class="w-full text-body">
                <thead>
                    <tr class="text-left text-meta text-ink-3">
                        <th class="px-3 py-1.5 font-medium">{{ __('Designer') }}</th>
                        <th class="px-3 py-1.5 font-medium">{{ __('Today') }}</th>
                        <th class="px-3 py-1.5 text-right font-medium">{{ __('Points') }}</th>
                        <th class="px-3 py-1.5 text-right font-medium">{{ __('Carried over') }}</th>
                        <th class="px-3 py-1.5 text-right font-medium">{{ __('In design') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($board['team'] as $row)
                        @php($percent = $row['planned'] > 0 ? (int) round($row['done'] / $row['planned'] * 100) : 0)
                        <tr wire:key="team-{{ $row['person']->id }}" class="hover:bg-sunken">
                            <td class="px-3 py-1.5">
                                <a href="{{ route('plan-week', ['designer' => $row['person']->id]) }}" wire:navigate class="flex min-w-0 items-center gap-2">
                                    <x-ui.person :person="$row['person']" size="sm" />
                                    <span class="truncate font-medium text-ink">{{ $row['person']->name }}</span>
                                </a>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 w-24 overflow-hidden rounded-full bg-sunken"><div class="h-full rounded-full bg-ok" style="width: {{ $percent }}%"></div></div>
                                    <span class="text-meta tabular-nums text-ink-2">{{ $row['done'] }}/{{ $row['planned'] }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-1.5 text-right tabular-nums text-ink-2">{{ $row['points'] }}</td>
                            <td @class(['px-3 py-1.5 text-right tabular-nums', 'font-semibold text-warn' => $row['carried'] > 0, 'text-ink-3' => $row['carried'] === 0])>{{ $row['carried'] }}</td>
                            <td @class(['px-3 py-1.5 text-right tabular-nums', 'font-semibold text-danger' => $row['wipLimit'] > 0 && $row['wipUsed'] > $row['wipLimit'], 'text-ink-2' => ! ($row['wipLimit'] > 0 && $row['wipUsed'] > $row['wipLimit'])])>{{ $row['wipUsed'] }}/{{ $row['wipLimit'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-3 text-meta text-ink-3">{{ __('No designers yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-today.panel>

        <x-today.panel :title="__('Pipeline')" icon="workflow" :href="route('board')" :link-label="__('Board')">
            <div class="grid divide-y divide-line md:grid-cols-3 md:divide-x md:divide-y-0">
                @foreach($areas as $area => $statuses)
                    <div class="min-w-0 px-3 py-2">
                        <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-3">{{ \App\Domain\Delivery\Enums\Area::from($area)->label() }} · {{ $statuses->sum(fn ($status) => $pipeline[$status->value] ?? 0) }}</p>
                        <ul class="space-y-1">
                            @foreach($statuses as $status)
                                @php($count = $pipeline[$status->value] ?? 0)
                                <li class="flex items-center gap-2 text-meta" title="{{ $status->label() }}: {{ $count }}">
                                    <span class="w-24 shrink-0 truncate text-ink-2">{{ $status->label() }}</span>
                                    <span class="h-1.5 min-w-4 flex-1 overflow-hidden rounded-full bg-sunken"><span class="block h-full rounded-full bg-ink-3" style="width: {{ $count > 0 ? max(3, (int) round($count / $maxStatus * 100)) : 0 }}%"></span></span>
                                    <span class="w-7 shrink-0 text-right tabular-nums text-ink">{{ $count }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-today.panel>
        </div>

        <x-today.panel class="lg:col-span-5" :title="__('Promises at risk')" :count="$board['promises']['total']" :count-tone="$board['promises']['total'] > 0 ? 'danger' : 'ok'" icon="alarm-clock" :href="route('overview', ['due' => 1])" :link-label="__('Overview')">
            @if($board['promises']['items']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('No client promise is at risk.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($board['promises']['items'] as $workOrder)
                        <li wire:key="promise-{{ $workOrder->id }}" class="hover:bg-sunken">
                            <a href="{{ route('work-orders.show', $workOrder) }}" wire:navigate class="flex min-w-0 items-center gap-2 px-3 py-1.5">
                                <x-ui.tag :tone="$workOrder->promised_date->isPast() && ! $workOrder->promised_date->isToday() ? 'danger' : 'warn'" class="shrink-0 tabular-nums">{{ $workOrder->promised_date->translatedFormat('j M') }}</x-ui.tag>
                                @if($workOrder->number)<x-wo-badge :number="$workOrder->number" class="px-1! py-0! text-[10px]!" />@endif
                                <span class="min-w-0 flex-1 truncate text-body font-medium text-ink">{{ \App\Support\TitleCase::from($workOrder->displayName()) ?: '—' }}</span>
                                <span class="max-w-[35%] shrink-0 truncate text-meta text-ink-3">{{ $workOrder->deliverables->pluck('assignee.name')->filter()->unique()->map(fn ($name) => \Illuminate\Support\Str::before($name, ' '))->implode(', ') ?: __('Unassigned') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>
    </div>

    <div class="grid gap-3 lg:grid-cols-3">
        <x-today.panel :title="__('To plan')" :count="$board['toPlan']['total']" icon="inbox" :href="route('plan-week')" :link-label="__('Week planner')">
            @if($board['toPlan']['items']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('Nothing ready to plan.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($board['toPlan']['items'] as $deliverable)
                        <x-today.item :deliverable="$deliverable" wire:key="plan-{{ $deliverable->id }}">
                            @if($deliverable->workOrder?->promised_date)
                                <x-slot:aside><x-ui.tag class="tabular-nums">{{ $deliverable->workOrder->promised_date->translatedFormat('j M') }}</x-ui.tag></x-slot:aside>
                            @endif
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>

        <x-today.panel :title="__('Waiting on a decision')" icon="hand" :href="route('resolver')" :link-label="__('Resolver')">
            <div class="divide-y divide-line">
                @foreach([
                    [__('Blocked'), $decisions['blocked'], $decisions['blockedTotal'], 'block'],
                    [__('In internal review'), $decisions['internalReview'], $decisions['internalReviewTotal'], 'days'],
                    [__('With the client'), $decisions['clientWaiting'], $decisions['clientWaitingTotal'], 'days'],
                ] as [$label, $items, $total, $aside])
                    <div>
                        <p class="flex items-center justify-between px-3 pt-2 text-[11px] font-semibold uppercase tracking-wide text-ink-3"><span>{{ $label }}</span><span class="tabular-nums">{{ $total }}</span></p>
                        <ul class="pb-1">
                            @forelse($items->take(4) as $deliverable)
                                <x-today.item :deliverable="$deliverable" wire:key="decision-{{ $aside }}-{{ $deliverable->id }}">
                                    <x-slot:aside>
                                        @if($aside === 'block')
                                            <span class="max-w-28 truncate text-meta text-ink-3">{{ $deliverable->openBlock?->owner?->name ?? $deliverable->openBlock?->reason?->label() }}</span>
                                        @else
                                            @php($waited = $days($deliverable))
                                            <span @class(['text-meta tabular-nums', 'font-semibold text-danger' => $waited >= 7, 'text-warn' => $waited >= 3 && $waited < 7, 'text-ink-3' => $waited < 3])>{{ __(':days d', ['days' => $waited]) }}</span>
                                        @endif
                                    </x-slot:aside>
                                </x-today.item>
                            @empty
                                <li class="px-3 py-1 text-meta text-ink-3">{{ __('None.') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-today.panel>

        <x-today.panel :title="__('Follow-ups due')" :count="$board['followUps']->count()" icon="mail" :count-tone="$board['followUps']->isNotEmpty() ? 'warn' : 'neutral'">
            @if($board['followUps']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('No follow-ups due.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($board['followUps'] as $alert)
                        <x-today.item :deliverable="$alert->deliverable" wire:key="falert-{{ $alert->id }}">
                            <x-slot:aside>
                                <span class="hidden max-w-20 truncate text-meta text-ink-3 2xl:inline">{{ \Illuminate\Support\Str::before((string) $alert->recipient?->name, ' ') }}</span>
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

    @if($pulse)
        @php($maxWeek = max(1, ...array_map(fn ($week) => max($week['created'], $week['finished']), $pulse['weeks'])))
        <x-today.panel :title="__('Last 8 weeks')" icon="bar-chart-3" :href="route('analytics')" :link-label="__('Analytics')">
            <div class="flex items-end gap-4 px-3 pb-2 pt-3">
                <div class="grid flex-1 grid-cols-8 items-end gap-2" style="height: 96px;">
                    @foreach($pulse['weeks'] as $week)
                        <div class="flex h-full items-end justify-center gap-0.5" title="{{ __('Week of :date', ['date' => \Carbon\CarbonImmutable::parse($week['week'])->translatedFormat('j M')]) }}: {{ __(':created new, :finished finished', ['created' => $week['created'], 'finished' => $week['finished']]) }}">
                            <span class="w-3 rounded-t bg-ink" style="height: {{ max(2, (int) round($week['created'] / $maxWeek * 100)) }}%"></span>
                            <span class="w-3 rounded-t bg-ok" style="height: {{ max(2, (int) round($week['finished'] / $maxWeek * 100)) }}%"></span>
                        </div>
                    @endforeach
                </div>
                <div class="w-40 shrink-0 space-y-1 text-meta">
                    <p class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-ink"></span>{{ __('New work orders') }}</p>
                    <p class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-ok"></span>{{ __('Deliverables finished') }}</p>
                    <p class="pt-1 text-ink-3">{{ __(':count open work orders', ['count' => number_format($pulse['openWorkOrders'])]) }}</p>
                </div>
            </div>
            <div class="grid grid-cols-8 gap-2 px-3 pb-2 pr-47 text-center text-[10px] text-ink-3">
                @foreach($pulse['weeks'] as $week)
                    <span>{{ \Carbon\CarbonImmutable::parse($week['week'])->translatedFormat('j M') }}</span>
                @endforeach
            </div>
        </x-today.panel>
    @endif
</div>
