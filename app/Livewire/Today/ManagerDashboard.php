<?php

namespace App\Livewire\Today;

use App\Application\Delivery\Actions\ResolveAlert;
use App\Application\Delivery\Queries\DashboardQuery;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Support\Roles;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The coordinator's and design lead's Today (admins get the weekly pulse too): how the team's day is going, client
 * promises at risk, the pipeline, work to plan, decisions waiting, and follow-ups due. Read-only when previewed.
 */
class ManagerDashboard extends Component
{
    #[Locked]
    public bool $withPulse = false;

    #[Locked]
    public bool $readOnly = false;

    public function mount(bool $withPulse = false, bool $readOnly = false): void
    {
        abort_unless(Roles::isManager(auth()->user()) || TodayPage::isPreviewer(auth()->user()), 403);
        $this->withPulse = $withPulse;
        $this->readOnly = $readOnly || ! Roles::isManager(auth()->user());
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function board(): array
    {
        $query = app(DashboardQuery::class);

        return [
            'team' => $query->team(),
            'promises' => $query->promisesAtRisk(),
            'toPlan' => $query->toPlan(),
            'decisions' => $query->decisions(),
            'pipeline' => $query->pipeline(),
            'followUps' => $query->alerts(null),
            'pulse' => $this->withPulse ? $query->pulse() : null,
        ];
    }

    public function resolveAlert(int $alertId): void
    {
        abort_if($this->readOnly, 403);
        $alert = Alert::query()->open()->findOrFail($alertId);

        try {
            app(ResolveAlert::class)($alert, auth()->user());
        } catch (WorkflowException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), type: 'error');
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: __('You are not allowed to do this.'), type: 'error');
        }

        unset($this->board);
    }

    #[On('deliverable-changed')]
    public function refresh(): void
    {
        unset($this->board);
    }

    public function render()
    {
        return view('livewire.today.manager-dashboard');
    }
}
