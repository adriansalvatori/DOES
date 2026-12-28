<?php

namespace App\Application\Delivery\Queries;

use App\Application\Delivery\Data\WorkOrderTab;
use App\Application\Delivery\Queries\Support\WorkOrderTabExpression;
use App\Domain\Delivery\Enums\AlertKind;
use App\Domain\Delivery\Enums\CloseReason;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Models\Lead;
use App\Domain\Scheduling\WipPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each role's Today dashboard shows. Every list is capped and every count is one query, so the page costs the
 * same whatever the data. Tasks belong to their own person, else to the deliverable's designer (as in Plan week).
 */
class DashboardQuery
{
    public const CAP = 12;

    private const DELIVERABLE = ['workOrder.client', 'workOrder.clientLocation', 'assignee', 'openBlock', 'openHold'];

    public function __construct(private WipPolicy $wip, private ResolverQuery $resolver) {}

    // Designer --------------------------------------------------------------------------------------------------------

    /**
     * A designer's day: today's tasks, what carried over, the rest of the week, work that is not on the plan, work
     * waiting on others, follow-ups due, and how the week is going.
     *
     * @return array<string, mixed>
     */
    public function designerDay(User $person, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $today = $now->toDateString();
        $weekStart = $now->startOfWeek(CarbonInterface::MONDAY);

        $tasksFor = fn (): Builder => $this->tasksOf($person->getKey())->with(['deliverable' => fn ($deliverables) => $deliverables->with(self::DELIVERABLE)]);

        $todayTasks = $tasksFor()->whereDate('scheduled_date', $today)->orderBy('sort_order')->orderBy('id')->get();
        $carried = $tasksFor()->whereDate('scheduled_date', '<', $today)->where('status', '!=', 'done')
            ->whereHas('deliverable', fn (Builder $deliverables) => $deliverables->active())
            ->orderBy('scheduled_date')->limit(self::CAP)->get();
        $upcoming = $tasksFor()->whereDate('scheduled_date', '>', $today)->whereDate('scheduled_date', '<=', $now->addDays(7)->toDateString())
            ->where('status', '!=', 'done')->orderBy('scheduled_date')->orderBy('sort_order')->limit(30)->get()
            ->groupBy(fn (Task $task): string => $task->scheduled_date->toDateString());

        $mine = fn (): Builder => Deliverable::query()->inWorkspace()->active()->assignedTo($person);
        // Planned for today with no open task: a card of its own, as in Plan week.
        $plannedPieces = $mine()->inStatus([DeliverableStatus::READY, DeliverableStatus::IN_DESIGN])
            ->whereDate('planned_for', $today)
            ->whereDoesntHave('tasks', fn (Builder $tasks) => $tasks->where('status', '!=', 'done'))
            ->with(self::DELIVERABLE)->orderBy('id')->limit(self::CAP)->get();
        $notPlanned = $mine()->inStatus([DeliverableStatus::READY, DeliverableStatus::IN_DESIGN, DeliverableStatus::PRODUCTION_FILES])
            ->notBlocked()
            ->where(fn (Builder $unplanned) => $unplanned->whereNull('planned_for')->orWhereDate('planned_for', '<', $today))
            ->whereDoesntHave('tasks', fn (Builder $tasks) => $tasks->where('status', '!=', 'done')->whereDate('scheduled_date', '>=', $today))
            ->with(self::DELIVERABLE)->orderBy('id')->limit(self::CAP)->get();
        $waiting = $mine()->inStatus([DeliverableStatus::INTERNAL_REVIEW, DeliverableStatus::CLIENT_REVIEW])
            ->with(self::DELIVERABLE)->orderBy('id')->limit(self::CAP)->get();

        $done = fn (CarbonInterface $from): Builder => $this->tasksOf($person->getKey())->where('status', 'done')->where('completed_at', '>=', $from->toDateTimeString());

        return [
            'today' => $todayTasks,
            'plannedPieces' => $plannedPieces,
            'carried' => $carried,
            'upcoming' => $upcoming,
            'notPlanned' => $notPlanned,
            'waiting' => $waiting,
            'waitingSince' => $this->since($waiting),
            'followUps' => $this->alerts($person->getKey(), $now),
            'stats' => [
                'open' => $todayTasks->reject(fn (Task $task): bool => $task->isDone())->count() + $carried->count() + $plannedPieces->count(),
                'doneToday' => $todayTasks->filter(fn (Task $task): bool => $task->isDone())->count(),
                'pointsToday' => (int) $done($now->startOfDay())->sum('points'),
                'pointsWeek' => (int) $done($weekStart)->sum('points'),
                'plannedWeek' => (int) $this->tasksOf($person->getKey())->whereBetween('scheduled_date', [$weekStart->toDateString(), $weekStart->addDays(4)->toDateString()])->sum('points'),
                'wipUsed' => $mine()->inStatus(DeliverableStatus::IN_DESIGN)->notBlocked()->count(),
                'wipLimit' => $this->wip->limitFor($person),
            ],
        ];
    }

    // Manager ---------------------------------------------------------------------------------------------------------

    /**
     * Each designer's day at a glance: tasks done of planned, points, what carried over, WIP against the limit.
     *
     * @return list<array{person: User, planned: int, done: int, points: int, carried: int, wipUsed: int, wipLimit: int}>
     */
    public function team(?CarbonInterface $now = null): array
    {
        $today = CarbonImmutable::instance($now ?? now())->toDateString();
        $people = User::query()->designTeam()->orderBy('name')->get();
        $person = 'COALESCE(related_tasks.assignee_user_id, orders.assignee_id)';
        $base = fn (): \Illuminate\Database\Query\Builder => DB::table('related_tasks')
            ->join('orders', 'orders.id', '=', 'related_tasks.order_id')
            ->whereNull('related_tasks.deleted_at')->whereNull('orders.deleted_at')->where('orders.in_backlog', false);

        $todayStats = $base()->whereDate('related_tasks.scheduled_date', $today)
            ->selectRaw("{$person} as person, COUNT(*) as planned, SUM(CASE WHEN related_tasks.status = 'done' THEN 1 ELSE 0 END) as done, SUM(CASE WHEN related_tasks.status = 'done' THEN COALESCE(related_tasks.points, 0) ELSE 0 END) as points")
            ->groupByRaw($person)->get()->keyBy('person');
        $carried = $base()->whereDate('related_tasks.scheduled_date', '<', $today)->where('related_tasks.status', '!=', 'done')
            ->where(fn ($open) => $open->whereNull('orders.status')->orWhere('orders.status', '!=', DeliverableStatus::DONE->value))
            ->selectRaw("{$person} as person, COUNT(*) as total")->groupByRaw($person)->pluck('total', 'person');
        $wip = Deliverable::query()->inWorkspace()->inStatus(DeliverableStatus::IN_DESIGN)->notBlocked()->whereNotNull('assignee_id')
            ->toBase()->selectRaw('assignee_id, COUNT(*) as total')->groupBy('assignee_id')->pluck('total', 'assignee_id');

        return $people->map(fn (User $user): array => [
            'person' => $user,
            'planned' => (int) ($todayStats[$user->id]->planned ?? 0),
            'done' => (int) ($todayStats[$user->id]->done ?? 0),
            'points' => (int) ($todayStats[$user->id]->points ?? 0),
            'carried' => (int) ($carried[$user->id] ?? 0),
            'wipUsed' => (int) ($wip[$user->id] ?? 0),
            'wipLimit' => $this->wip->limitFor($user),
        ])->all();
    }

    /**
     * Work orders whose client promise is past or within two working days and still has open work.
     *
     * @return array{items: Collection<int, WorkOrder>, total: int}
     */
    public function promisesAtRisk(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $query = WorkOrder::query()->inWorkspace()
            ->whereNotNull('promised_date')
            ->whereDate('promised_date', '<=', $now->addWeekdays(2)->toDateString())
            ->whereHas('deliverables', fn (Builder $deliverables) => $deliverables->active()->inWorkspace());

        return [
            'items' => (clone $query)->with(['client', 'clientLocation', 'deliverables' => fn ($deliverables) => $deliverables->active()->with('assignee')])
                ->orderBy('promised_date')->limit(self::CAP)->get(),
            'total' => $query->count(),
        ];
    }

    /**
     * Ready work nobody has planned yet, soonest promise first.
     *
     * @return array{items: Collection<int, Deliverable>, total: int}
     */
    public function toPlan(): array
    {
        $query = fn (): Builder => Deliverable::query()->inWorkspace()->inStatus(DeliverableStatus::READY)->whereNull('planned_for')->notBlocked();

        return [
            'items' => $query()->leftJoin('work_orders', 'work_orders.id', '=', 'orders.work_order_id')->select('orders.*')
                ->orderByRaw('work_orders.promised_date IS NULL')->orderBy('work_orders.promised_date')->orderBy('orders.id')
                ->with(self::DELIVERABLE)->limit(8)->get(),
            'total' => $query()->count(),
        ];
    }

    /**
     * What is waiting on a decision: blocked work, internal reviews, client approvals going quiet, holds.
     *
     * @return array<string, mixed>
     */
    public function decisions(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $open = fn (): Builder => Deliverable::query()->inWorkspace()->active();
        $clientWaiting = $open()->inStatus(DeliverableStatus::CLIENT_REVIEW)->with(self::DELIVERABLE)->orderBy('last_sent_to_client_at')->limit(self::CAP)->get();
        $internalReview = $open()->inStatus(DeliverableStatus::INTERNAL_REVIEW)->with(self::DELIVERABLE)->orderBy('id')->limit(self::CAP)->get();

        return [
            'blocked' => $open()->blocked()->with([...self::DELIVERABLE, 'openBlock.owner'])->orderBy('id')->limit(self::CAP)->get(),
            'blockedTotal' => $open()->blocked()->count(),
            'internalReview' => $internalReview,
            'internalReviewTotal' => $open()->inStatus(DeliverableStatus::INTERNAL_REVIEW)->count(),
            'clientWaiting' => $clientWaiting,
            'clientWaitingTotal' => $open()->inStatus(DeliverableStatus::CLIENT_REVIEW)->count(),
            'onHoldTotal' => $open()->onHold()->count(),
            'since' => $this->since($internalReview->merge($clientWaiting)),
        ];
    }

    /**
     * How many open deliverables sit in each status, in workflow order.
     *
     * @return array<string, int>
     */
    public function pipeline(): array
    {
        $counts = Deliverable::query()->inWorkspace()->active()->toBase()
            ->selectRaw("COALESCE(status, 'intake') as code, COUNT(*) as total")->groupBy('code')->pluck('total', 'code');

        return collect(DeliverableStatus::cases())
            ->reject(fn (DeliverableStatus $status): bool => $status === DeliverableStatus::DONE)
            ->mapWithKeys(fn (DeliverableStatus $status): array => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->all();
    }

    /**
     * Follow-ups due by today: for one person, or for everyone.
     *
     * @param  list<AlertKind>|null  $kinds
     * @return Collection<int, Alert>
     */
    public function alerts(?int $personId, ?CarbonInterface $now = null, ?array $kinds = null): Collection
    {
        return Alert::query()->open()
            ->whereDate('due_on', '<=', CarbonImmutable::instance($now ?? now())->toDateString())
            ->when($personId !== null, fn (Builder $query) => $query->where('user_id', $personId))
            ->when($kinds !== null, fn (Builder $query) => $query->whereIn('kind', array_map(fn (AlertKind $kind): string => $kind->value, $kinds)))
            ->whereHas('deliverable', fn (Builder $deliverables) => $deliverables->inWorkspace())
            ->with(['deliverable.workOrder.client', 'recipient'])
            ->orderBy('due_on')->limit(self::CAP)->get();
    }

    /**
     * The shop this week against last week, plus eight weeks of new and finished work for the trend.
     *
     * @return array<string, mixed>
     */
    public function pulse(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $weekStart = $now->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $created = fn (CarbonInterface $from, CarbonInterface $to): int => WorkOrder::query()->whereBetween('created_at', [$from, $to])->count();
        $finished = fn (CarbonInterface $from, CarbonInterface $to): int => Deliverable::query()->inStatus(DeliverableStatus::DONE)
            ->where(fn (Builder $completed) => $completed->whereNull('close_reason')->orWhere('close_reason', CloseReason::COMPLETED->value))
            ->whereBetween('closed_at', [$from, $to])->count();

        $weeks = collect(range(7, 0))->map(function (int $back) use ($weekStart, $created, $finished): array {
            $from = $weekStart->subWeeks($back);
            $to = $from->addWeek()->subSecond();

            return ['week' => $from->toDateString(), 'created' => $created($from, $to), 'finished' => $finished($from, $to)];
        })->all();

        return [
            'createdThisWeek' => $weeks[7]['created'],
            'createdLastWeek' => $weeks[6]['created'],
            'finishedThisWeek' => $weeks[7]['finished'],
            'finishedLastWeek' => $weeks[6]['finished'],
            'openWorkOrders' => WorkOrder::query()->inWorkspace()->whereRaw('('.WorkOrderTabExpression::sql().') != ?', [WorkOrderTab::DONE->value])->count(),
            'weeks' => $weeks,
        ];
    }

    // Customer service ------------------------------------------------------------------------------------------------

    /**
     * Customer service: blocks and holds to resolve, client follow-ups due, approvals going quiet, hand-overs to
     * arrange and new work to set up.
     *
     * @return array<string, mixed>
     */
    public function customerService(User $person, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $open = fn (): Builder => Deliverable::query()->inWorkspace()->active();
        $clientWaiting = $open()->inStatus(DeliverableStatus::CLIENT_REVIEW)->with(self::DELIVERABLE)->orderBy('last_sent_to_client_at')->limit(self::CAP)->get();
        $handovers = $open()->inStatus([DeliverableStatus::PRODUCED, DeliverableStatus::FULFILLMENT])->with(self::DELIVERABLE)->orderBy('id')->limit(30)->get();

        return [
            'resolver' => $this->resolver->run($person->getKey(), $now),
            'followUps' => $this->alerts(null, $now, [AlertKind::WELCOME_EMAIL, AlertKind::CLIENT_FOLLOW_UP_1, AlertKind::CLIENT_FOLLOW_UP_2, AlertKind::CLIENT_FOLLOW_UP_3, AlertKind::DELAY_NOTICE, AlertKind::REQUEST_INFO]),
            'clientWaiting' => $clientWaiting,
            'since' => $this->since($clientWaiting),
            'handovers' => $handovers->groupBy(fn (Deliverable $deliverable): string => $deliverable->workOrder?->fulfillment_method?->value ?? 'unknown'),
            'intake' => $open()->inStatus(DeliverableStatus::INTAKE)->with(self::DELIVERABLE)->latest('id')->limit(8)->get(),
        ];
    }

    // Sales -----------------------------------------------------------------------------------------------------------

    /**
     * Sales: new work this week, finished work whose estimate is not invoiced yet, and the clients with the most open work.
     *
     * @return array<string, mixed>
     */
    public function sales(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $finished = fn (): Builder => WorkOrder::query()->inWorkspace()
            ->whereRaw('('.WorkOrderTabExpression::sql().') = ?', [WorkOrderTab::DONE->value])
            ->whereHas('deliverables', fn (Builder $deliverables) => $deliverables->where('closed_at', '>=', $now->subDays(30)->toDateTimeString()))
            ->whereDoesntHave('deliverables', fn (Builder $deliverables) => $deliverables->whereNotNull('review_status'));

        return [
            'newLeads' => Lead::query()->where('status', LeadStatus::NEW)->count(),
            'newThisWeek' => WorkOrder::query()->where('created_at', '>=', $now->startOfWeek(CarbonInterface::MONDAY)->toDateTimeString())
                ->with(['client', 'clientLocation'])->latest('id')->limit(self::CAP)->get(),
            'toInvoice' => $finished()->with(['client', 'clientLocation'])->latest('updated_at')->limit(self::CAP)->get(),
            'toInvoiceTotal' => $finished()->count(),
            'topClients' => DB::table('work_orders')->join('clients', 'clients.id', '=', 'work_orders.client_id')
                ->whereNull('work_orders.deleted_at')
                ->whereRaw('('.WorkOrderTabExpression::sql().") IN ('active', 'production', 'fulfillment')")
                ->selectRaw('clients.id, clients.name, COUNT(*) as total')->groupBy('clients.id', 'clients.name')
                ->orderByDesc('total')->limit(8)->get(),
        ];
    }

    // Helpers ---------------------------------------------------------------------------------------------------------

    /**
     * Tasks that belong to a person: their own, or their deliverable's when the task has no person.
     *
     * @return Builder<Task>
     */
    private function tasksOf(int $personId): Builder
    {
        return Task::query()
            ->whereHas('deliverable', fn (Builder $deliverables) => $deliverables->inWorkspace())
            ->where(fn (Builder $mine) => $mine->where('assignee_user_id', $personId)
                ->orWhere(fn (Builder $inherited) => $inherited->whereNull('assignee_user_id')
                    ->whereHas('deliverable', fn (Builder $deliverables) => $deliverables->where('assignee_id', $personId))));
    }

    /**
     * When each deliverable reached its current status (the last move), for "waiting N days".
     *
     * @param  Collection<int, Deliverable>  $deliverables
     * @return array<int, CarbonImmutable>
     */
    private function since(Collection $deliverables): array
    {
        if ($deliverables->isEmpty()) {
            return [];
        }

        $moved = DB::table('order_events')->whereIn('order_id', $deliverables->modelKeys())->where('event_type', 'deliverable_moved')
            ->groupBy('order_id')->selectRaw('order_id, MAX(created_at) as at')->pluck('at', 'order_id');

        return $deliverables->mapWithKeys(fn (Deliverable $deliverable): array => [
            $deliverable->id => CarbonImmutable::parse($moved[$deliverable->id] ?? $deliverable->last_sent_to_client_at ?? $deliverable->updated_at),
        ])->all();
    }
}
