<?php

namespace App\Application\Delivery\Actions;

use App\Application\Delivery\Actions\Concerns\AuthorizesActor;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Support\DeliveryLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Updates the planned date (scheduled_date) of a single task without touching other tasks, its deliverable, or its work order.
 */
class RescheduleTask
{
    use AuthorizesActor;

    public function __construct(private DeliveryLog $log) {}

    public function __invoke(Task $task, CarbonInterface $scheduledDate, ?User $actor = null): Task
    {
        $deliverable = $task->deliverable;

        if ($deliverable !== null) {
            $this->authorizeActor($actor, 'manageTasks', $deliverable);
        } else {
            $this->authorizeActor($actor, 'plan', $task);
        }

        return DB::transaction(function () use ($task, $deliverable, $scheduledDate, $actor): Task {
            $task->refresh();
            $from = $task->scheduled_date?->toDateString();
            $to = $scheduledDate->toDateString();

            if ($from === $to) {
                return $task;
            }

            $task->forceFill(['scheduled_date' => $to])->save();

            if ($deliverable !== null) {
                $this->log->record($deliverable, 'task_rescheduled', $actor, $from, $to, ['task_id' => $task->getKey()]);
            }

            return $task;
        });
    }
}
