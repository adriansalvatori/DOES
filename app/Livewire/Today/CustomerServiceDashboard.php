<?php

namespace App\Livewire\Today;

use App\Application\Delivery\Actions\ResolveAlert;
use App\Application\Delivery\Queries\DashboardQuery;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Support\Roles;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Customer service's Today: blocks and holds to resolve, client follow-ups due, approvals going quiet, hand-overs to
 * arrange (pick-ups, deliveries, installations) and new work to set up. Read-only when previewed.
 */
class CustomerServiceDashboard extends Component
{
    #[Locked]
    public int $personId;

    #[Locked]
    public bool $readOnly = false;

    public function mount(int $personId, bool $readOnly = false): void
    {
        $viewer = auth()->user();
        abort_unless($viewer !== null && ($viewer->isCustomerService() || Roles::isManager($viewer) || TodayPage::isPreviewer($viewer)), 403);
        $this->personId = $personId;
        $this->readOnly = $readOnly || ! ($viewer->isCustomerService() || Roles::isManager($viewer));
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function desk(): array
    {
        return app(DashboardQuery::class)->customerService(User::query()->findOrFail($this->personId));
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

        unset($this->desk);
    }

    #[On('deliverable-changed')]
    public function refresh(): void
    {
        unset($this->desk);
    }

    public function render()
    {
        return view('livewire.today.customer-service-dashboard');
    }
}
