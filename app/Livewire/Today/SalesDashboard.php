<?php

namespace App\Livewire\Today;

use App\Application\Delivery\Queries\DashboardQuery;
use App\Domain\Delivery\Support\Roles;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Sales' Today: new work this week, finished work whose estimate has not become an invoice, and the clients with the
 * most open work. Nothing to change here, so it is the same when previewed.
 */
class SalesDashboard extends Component
{
    public function mount(): void
    {
        $viewer = auth()->user();
        abort_unless($viewer !== null && ($viewer->isSales() || Roles::isManager($viewer) || TodayPage::isPreviewer($viewer)), 403);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function desk(): array
    {
        return app(DashboardQuery::class)->sales();
    }

    public function render()
    {
        return view('livewire.today.sales-dashboard');
    }
}
