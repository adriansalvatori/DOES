<?php

namespace App\Application\Delivery\Queries;

use App\Application\Delivery\Data\PlanWeek;
use App\Domain\Delivery\Enums\TaskAudience;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Support\TaskTypes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The numbers beside Plan week, worked out from the rows already on screen (no extra queries per card): today's
 * progress, the week's points against the plan, how much of the plan was kept on its day, what carried over, a
 * day-by-day strip, and the week's tasks grouped by type.
 */
class PlanWeekProgress
{
    public function __construct(private TaskTypes $types) {}

    /**
     * @param  list<array{assignee: mixed, limit: int, cells: array<string, array{tasks: Collection<int, Task>, deliverables: Collection<int, mixed>, points: int, open: int, used: int}>}>  $rows
     * @return array{
     *     today: array{date: CarbonImmutable, total: int, done: int, points: int, pointsDone: int}|null,
     *     week: array{total: int, done: int, points: int, pointsDone: int},
     *     onTime: array{kept: int, due: int}|null,
     *     carried: int,
     *     days: list<array{date: CarbonImmutable, total: int, done: int, isToday: bool, isPast: bool}>,
     *     groups: list<array{label: string, audience: TaskAudience, open: Collection<int, Task>, done: Collection<int, Task>}>
     * }
     */
    public function for(PlanWeek $plan, array $rows, ?CarbonInterface $now = null): array
    {
        $todayKey = CarbonImmutable::instance($now ?? now())->toDateString();
        $days = [];
        $weekTasks = collect();
        $weekBare = 0;
        $todayStats = null;

        foreach ($plan->days as $day) {
            $key = $day->toDateString();
            $tasks = collect($rows)->flatMap(fn (array $row): array => $row['cells'][$key]['tasks']->all());
            $bare = collect($rows)->sum(fn (array $row): int => $row['cells'][$key]['deliverables']->count());
            $done = $tasks->filter(fn (Task $task): bool => $task->isDone());

            $days[] = ['date' => $day, 'total' => $tasks->count() + $bare, 'done' => $done->count(), 'isToday' => $key === $todayKey, 'isPast' => $key < $todayKey];
            $weekTasks = $weekTasks->merge($tasks);
            $weekBare += $bare;

            if ($key === $todayKey) {
                $todayStats = [
                    'date' => $day,
                    'total' => $tasks->count() + $bare,
                    'done' => $done->count(),
                    'points' => (int) $tasks->sum('points'),
                    'pointsDone' => (int) $done->sum('points'),
                ];
            }
        }

        $finished = $weekTasks->filter(fn (Task $task): bool => $task->isDone());
        $decided = $weekTasks->filter(fn (Task $task): bool => $task->scheduled_date->toDateString() < $todayKey || $task->isDone());

        return [
            'today' => $todayStats,
            // Like each day, the week counts planned pieces that have no tasks yet; they are never done.
            'week' => [
                'total' => $weekTasks->count() + $weekBare,
                'done' => $finished->count(),
                'points' => (int) $weekTasks->sum('points'),
                'pointsDone' => (int) $finished->sum('points'),
            ],
            'onTime' => $decided->isEmpty() ? null : [
                'kept' => $decided->filter(fn (Task $task): bool => $task->isDone() && $task->completed_at !== null && $task->completed_at->toDateString() <= $task->scheduled_date->toDateString())->count(),
                'due' => $decided->count(),
            ],
            'carried' => $weekTasks->filter(fn (Task $task): bool => ! $task->isDone() && $task->scheduled_date->toDateString() < $todayKey)->count(),
            'days' => $days,
            'groups' => $this->groups($weekTasks),
        ];
    }

    /**
     * The week's tasks by type, most open first; "Other tasks" always last.
     *
     * @param  Collection<int, Task>  $tasks
     * @return list<array{label: string, audience: TaskAudience, open: Collection<int, Task>, done: Collection<int, Task>}>
     */
    private function groups(Collection $tasks): array
    {
        $other = __('Other tasks');

        return $tasks->groupBy(fn (Task $task): string => $this->types->typeOf($task) ?? $other)
            ->map(fn (Collection $group, string $label): array => [
                'label' => $label,
                'audience' => $label === $other ? TaskAudience::DESIGN : $this->types->audienceOf($group->first()),
                'open' => $group->reject(fn (Task $task): bool => $task->isDone())->sortBy(fn (Task $task): string => $task->scheduled_date->toDateString())->values(),
                'done' => $group->filter(fn (Task $task): bool => $task->isDone())->values(),
            ])
            ->sortBy(fn (array $group): array => [$group['label'] === $other ? 1 : 0, -$group['open']->count(), $group['label']])
            ->values()->all();
    }
}
