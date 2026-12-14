<?php

namespace App\Application\Delivery\Actions;

use App\Application\Delivery\Actions\Concerns\AuthorizesActor;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Support\DeliveryLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a task (subtask) from a deliverable without affecting other tasks.
 */
class DeleteTask
{
    use AuthorizesActor;

    public function __construct(private DeliveryLog $log) {}

    public function __invoke(Task $task, ?User $actor = null): void
    {
        $deliverable = $task->deliverable;

        if ($deliverable !== null) {
            $this->authorizeActor($actor, 'manageTasks', $deliverable);
        } else {
            $this->authorizeActor($actor, 'plan', $task);
        }

        DB::transaction(function () use ($task, $deliverable, $actor): void {
            $taskId = $task->getKey();
            $title = $task->title;
            $task->delete();

            if ($deliverable !== null) {
                $this->log->record($deliverable, 'task_deleted', $actor, $title, null, ['task_id' => $taskId]);
            }
        });
    }
}
