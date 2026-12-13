@php
    $day = $this->day;
    $stats = $day['stats'];
    $person = $this->person;
    $planWeek = route('plan-week', ['designer' => $person->id]);
@endphp
<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <x-today.stat :label="__('Open today')" :value="$stats['open']" :hint="trans_choice('{0} nothing done yet|{1} 1 done|[2,*] :count done', $stats['doneToday'], ['count' => $stats['doneToday']])" />
        <x-today.stat :label="__('Carried over')" :value="$day['carried']->count()" :tone="$day['carried']->isNotEmpty() ? 'warn' : 'neutral'" :hint="__('unfinished from earlier days')" />
        <x-today.stat :label="__('Points this week')" :value="$stats['pointsWeek']" :hint="__(':points planned', ['points' => $stats['plannedWeek']])" :tone="$stats['plannedWeek'] > 0 && $stats['pointsWeek'] >= $stats['plannedWeek'] ? 'ok' : 'neutral'" />
        <x-today.stat :label="__('In design')" :value="$stats['wipUsed'].' / '.$stats['wipLimit']" :hint="__('work in progress limit')" :tone="$stats['wipLimit'] > 0 && $stats['wipUsed'] > $stats['wipLimit'] ? 'danger' : 'neutral'" />
        <x-today.stat :label="__('Follow-ups due')" :value="$day['followUps']->count()" :tone="$day['followUps']->isNotEmpty() ? 'warn' : 'neutral'" :hint="__('emails and calls')" />
    </div>

    @if($undoMessage !== '')
        <div class="flex items-center gap-3 rounded-control bg-ink px-3 py-2 text-meta text-white" role="status">
            <span class="min-w-0 flex-1 truncate">{{ $undoMessage }}</span>
            <button type="button" wire:click="undoTask" class="font-semibold underline">{{ __('Undo') }}</button>
            <button type="button" wire:click="dismissUndo" class="opacity-70 hover:opacity-100" aria-label="{{ __('Dismiss') }}"><x-lucide-x class="h-3.5 w-3.5" /></button>
        </div>
    @endif

    <div class="grid gap-3 lg:grid-cols-12">
        <x-today.panel class="lg:col-span-7" :title="__('Today')" :count="$day['today']->count() + $day['carried']->count() + $day['plannedPieces']->count()" icon="list-checks" :href="$planWeek" :link-label="__('Week planner')">
            @if($day['today']->isEmpty() && $day['carried']->isEmpty() && $day['plannedPieces']->isEmpty())
                <x-ui.empty icon="calendar-days" :title="__('Nothing planned for today')" :description="__('Pick something from “Not on your plan”, or ask for work in the Week planner.')" />
            @else
                <ul class="divide-y divide-line">
                    @foreach($day['carried'] as $task)
                        @include('livewire.today.partials.task', ['task' => $task, 'readOnly' => $readOnly, 'from' => $task->scheduled_date])
                    @endforeach
                    @foreach($day['plannedPieces'] as $deliverable)
                        <x-today.item :deliverable="$deliverable" wire:key="piece-{{ $deliverable->id }}">
                            <x-slot:aside><x-ui.tag>{{ __('No tasks yet') }}</x-ui.tag></x-slot:aside>
                        </x-today.item>
                    @endforeach
                    @foreach($day['today']->sortBy(fn ($task) => $task->isDone() ? 1 : 0) as $task)
                        @include('livewire.today.partials.task', ['task' => $task, 'readOnly' => $readOnly])
                    @endforeach
                </ul>
            @endif
        </x-today.panel>

        <div class="flex min-w-0 flex-col gap-3 lg:col-span-5">
            <x-today.panel :title="__('Follow-ups due')" :count="$day['followUps']->count()" icon="mail" :count-tone="$day['followUps']->isNotEmpty() ? 'warn' : 'neutral'">
                @if($day['followUps']->isEmpty())
                    <p class="px-3 py-3 text-meta text-ink-3">{{ __('No follow-ups due.') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach($day['followUps'] as $alert)
                            <x-today.item :deliverable="$alert->deliverable" wire:key="alert-{{ $alert->id }}">
                                <x-slot:aside>
                                    <x-ui.tag :tone="$alert->due_on->isPast() && ! $alert->due_on->isToday() ? 'danger' : 'warn'">{{ $alert->kind->label() }}</x-ui.tag>
                                    @unless($readOnly)
                                        <button type="button" wire:click="resolveAlert({{ $alert->id }})" class="ui-btn ui-btn-secondary ui-btn-sm">{{ __('Done') }}</button>
                                    @endunless
                                </x-slot:aside>
                            </x-today.item>
                        @endforeach
                    </ul>
                @endif
            </x-today.panel>

            <x-today.panel :title="__('Rest of the week')" icon="calendar-range" :href="$planWeek" :link-label="__('Week planner')">
                @if($day['upcoming']->isEmpty())
                    <p class="px-3 py-3 text-meta text-ink-3">{{ __('Nothing planned for the next days.') }}</p>
                @else
                    <div class="divide-y divide-line">
                        @foreach($day['upcoming'] as $date => $tasks)
                            <div class="px-3 py-1.5">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-3">{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('l j') }} · {{ trans_choice('{1} 1 task|[2,*] :count tasks', $tasks->count(), ['count' => $tasks->count()]) }}</p>
                                <ul>
                                    @foreach($tasks as $task)
                                        <li wire:key="next-{{ $task->id }}" class="flex min-w-0 items-center gap-1.5 py-0.5 text-body">
                                            <button type="button" class="min-w-0 flex-1 truncate text-left text-ink hover:underline" x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $task->order_id }} })">{{ $task->title }}</button>
                                            <span class="max-w-[45%] shrink-0 truncate text-meta text-ink-3">{{ \App\Support\TitleCase::from($task->deliverable->workOrder?->displayName() ?: $task->deliverable->company_name) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-today.panel>
        </div>
    </div>

    <div class="grid gap-3 lg:grid-cols-2">
        <x-today.panel :title="__('Not on your plan')" :count="$day['notPlanned']->count()" icon="inbox" :href="$planWeek" :link-label="__('Plan it')">
            @if($day['notPlanned']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('Everything you own has a day.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($day['notPlanned'] as $deliverable)
                        <x-today.item :deliverable="$deliverable" wire:key="np-{{ $deliverable->id }}">
                            <x-slot:aside><x-ui.tag>{{ $deliverable->status->label() }}</x-ui.tag></x-slot:aside>
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>

        <x-today.panel :title="__('Waiting on others')" :count="$day['waiting']->count()" icon="hourglass">
            @if($day['waiting']->isEmpty())
                <p class="px-3 py-3 text-meta text-ink-3">{{ __('Nothing waiting on review or the client.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($day['waiting'] as $deliverable)
                        @php($days = (int) $day['waitingSince'][$deliverable->id]->diffInDays(now()))
                        <x-today.item :deliverable="$deliverable" wire:key="wait-{{ $deliverable->id }}">
                            <x-slot:aside>
                                <x-ui.tag :tone="$deliverable->status === \App\Domain\Delivery\Enums\DeliverableStatus::CLIENT_REVIEW ? 'info' : 'neutral'">{{ $deliverable->status->label() }}</x-ui.tag>
                                <span @class(['text-meta tabular-nums', 'text-danger font-semibold' => $days >= 7, 'text-warn' => $days >= 3 && $days < 7, 'text-ink-3' => $days < 3])>{{ __(':days d', ['days' => $days]) }}</span>
                            </x-slot:aside>
                        </x-today.item>
                    @endforeach
                </ul>
            @endif
        </x-today.panel>
    </div>
</div>
