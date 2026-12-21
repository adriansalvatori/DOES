<?php

namespace App\Livewire\Orders;

use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\WorkOrder;
use App\Models\Client;
use App\Services\NavigationService;
use App\Support\TokenSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * Command palette (⌘K): work orders by number, client or description, deliverables by name, clients and quick actions.
 */
class HeaderSearch extends Component
{
    public const WORK_ORDER_LIMIT = 6;

    public const DELIVERABLE_LIMIT = 8;

    public const CLIENT_LIMIT = 4;

    public string $search = '';

    public function selectDeliverable(int $deliverableId): void
    {
        $this->dispatch('open-deliverable', deliverableId: $deliverableId);
        $this->reset('search');
    }

    public function selectClient(int $clientId): void
    {
        $this->dispatch('open-client-flyout', clientId: $clientId);
        $this->reset('search');
    }

    public function clearSearch(): void
    {
        $this->reset('search');
    }

    public function render(): View
    {
        $workOrders = collect();
        $deliverables = collect();
        $clientResults = collect();

        $search = trim($this->search);

        if ($search !== '') {
            $cleaned = trim(preg_replace('/\b(clients?|clientes?|empresas?|company|companies)\b/i', '', $search) ?? '');
            $searchTerm = $cleaned !== '' ? $cleaned : $search;

            $workOrders = TokenSearch::apply(
                WorkOrder::query()->with(['client:id,name', 'clientLocation:id,name'])->withCount('deliverables')->inWorkspace(),
                $searchTerm,
                fn (Builder $inner, string $like) => $inner
                    ->where('number', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhereHas('client', fn (Builder $clients) => $clients->where('name', 'like', $like)),
            )
                ->orderByDesc('id')
                ->limit(self::WORK_ORDER_LIMIT)
                ->get();

            $deliverables = TokenSearch::apply(
                Deliverable::query()->inWorkspace()->with(['workOrder:id,number,client_id,company_name', 'workOrder.client:id,name']),
                $searchTerm,
                fn (Builder $inner, string $like) => $inner
                    ->where('task_name', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhereHas('workOrder', fn (Builder $workOrders) => $workOrders
                        ->where('number', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhereHas('client', fn (Builder $clients) => $clients->where('name', 'like', $like))),
            )
                ->orderByDesc('updated_at')
                ->limit(self::DELIVERABLE_LIMIT)
                ->get();

            $clientResults = TokenSearch::apply(
                Client::query()->with(['locations:id,client_id,name,address'])->withCount('activeOrders'),
                $searchTerm,
                fn (Builder $inner, string $like) => $inner->where('name', 'like', $like),
            )
                ->orderBy('name')
                ->limit(self::CLIENT_LIMIT)
                ->get();
        }

        return view('livewire.orders.header-search', [
            'workOrders' => $workOrders,
            'deliverables' => $deliverables,
            'clientResults' => $clientResults,
            'destinations' => app(NavigationService::class)->destinations(auth()->user()),
        ]);
    }
}
