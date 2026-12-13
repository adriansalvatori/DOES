<?php

namespace App\Livewire\Today;

use App\Application\Delivery\Actions\CompleteTask;
use App\Application\Delivery\Actions\ReopenTask;
use App\Application\Delivery\Actions\ResolveAlert;
use App\Application\Delivery\Queries\DashboardQuery;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Support\Roles;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A designer's Today: tick today's tasks (with undo), see what carried over and the rest of the week, log follow-ups,
 * and spot work that is not on the plan or is waiting on someone else. Read-only when previewed.
 */
class DesignerDashboard extends Component
{
    #[Locked]
    public int $personId;

    #[Locked]
    public bool $readOnly = false;

    public ?int $undoTaskId = null;

    public string $undoMessage = '';

    public function mount(int $personId, bool $readOnly = false): void
    {
        $viewer = auth()->user();
        abort_unless($viewer !== null && ($viewer->getKey() === $personId || Roles::isManager($viewer) || TodayPage::isPreviewer($viewer)), 403);
        $this->personId = $personId;
        $this->readOnly = $readOnly || $viewer->getKey() !== $personId && ! Roles::isManager($viewer);
    }

    #[Computed]
    public function person(): User
    {
        return User::query()->findOrFail($this->personId);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function day(): array
    {
        return app(DashboardQuery::class)->designerDay($this->person);
    }

    public function toggleTask(int $taskId): void
    {
        abort_if($this->readOnly, 403);
        $task = Task::query()->with('deliverable')->findOrFail($taskId);

        $this->attempt(function () use ($task): void {
            Gate::forUser(auth()->user())->authorize('plan', [$task]);

            if ($task->isDone()) {
                app(ReopenTask::class)($task, auth()->user());
                $this->dismissUndo();

                return;
            }

            app(CompleteTask::class)($task, auth()->user());
            $this->undoTaskId = $task->getKey();
            $this->undoMessage = __('Done: :task', ['task' => $task->title]);
        });
    }

    public function undoTask(): void
    {
        if ($this->undoTaskId === null || $this->readOnly) {
            return;
        }

        $task = Task::query()->with('deliverable')->findOrFail($this->undoTaskId);
        $this->attempt(function () use ($task): void {
            Gate::forUser(auth()->user())->authorize('plan', [$task]);
            app(ReopenTask::class)($task, auth()->user());
        });
        $this->dismissUndo();
    }

    public function dismissUndo(): void
    {
        $this->undoTaskId = null;
        $this->undoMessage = '';
    }

    public function resolveAlert(int $alertId): void
    {
        abort_if($this->readOnly, 403);
        $alert = Alert::query()->open()->where('user_id', $this->personId)->findOrFail($alertId);

        $this->attempt(fn () => app(ResolveAlert::class)($alert, auth()->user()));
    }

    /**
     * The panel changed a deliverable: reload.
     */
    #[On('deliverable-changed')]
    public function refresh(): void
    {
        unset($this->day);
    }

    public function render()
    {
        return view('livewire.today.designer-dashboard');
    }

    private function attempt(callable $change): void
    {
        try {
            $change();
        } catch (WorkflowException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), type: 'error');
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: __('You can only plan your own work.'), type: 'error');
        }

        unset($this->day);
    }
}
