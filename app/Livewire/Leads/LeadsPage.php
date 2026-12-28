<?php

namespace App\Livewire\Leads;

use App\Application\Leads\Actions\ChangeLeadStatus;
use App\Application\Leads\Queries\LeadMatches;
use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Enums\LostReason;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Support\LeadAccess;
use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Quote requests from the website: the list on the left, one lead on the right. A lead stays out of companies and
 * work orders until someone links it or turns it into a work order.
 */
class LeadsPage extends Component
{
    use WithPagination;

    /** "open", or one of LeadStatus. */
    #[Url(as: 'tab')]
    public string $tab = 'open';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'lead')]
    public ?int $leadId = null;

    public string $note = '';

    public bool $choosingReason = false;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    /** Every Livewire call, not only the first page load. */
    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    public function setTab(string $tab): void
    {
        $this->tab = LeadStatus::tryFrom($tab) !== null ? $tab : 'open';
        $this->leadId = null;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openLead(int $id): void
    {
        $this->leadId = $id;
        $this->reset('note', 'choosingReason');
    }

    public function closeLead(): void
    {
        $this->leadId = null;
    }

    public function setStatus(string $status, ChangeLeadStatus $change): void
    {
        $status = LeadStatus::tryFrom($status);

        // Won only comes from a work order.
        if ($status === null || $status === LeadStatus::WON || $this->lead === null) {
            return;
        }

        if ($status === LeadStatus::LOST) {
            $this->choosingReason = true;

            return;
        }

        $change($this->lead, $status, $this->user());
        $this->forget();
    }

    public function lose(string $reason, ChangeLeadStatus $change): void
    {
        $reason = LostReason::tryFrom($reason);

        if ($reason === null || $this->lead === null) {
            return;
        }

        $change($this->lead, LeadStatus::LOST, $this->user(), $reason);
        $this->choosingReason = false;
        $this->forget();
    }

    public function assign(string $userId): void
    {
        $person = $this->team->firstWhere('id', (int) $userId);

        if ($this->lead === null || ($userId !== '' && $person === null) || $this->lead->assignee_id === $person?->id) {
            return;
        }

        $this->lead->update(['assignee_id' => $person?->id]);
        $this->lead->record(LeadEventType::ASSIGNED, $this->user(), ['text' => $person->name ?? '—']);
        $this->forget();
    }

    public function addNote(): void
    {
        $this->validate(['note' => ['required', 'string', 'max:5000']], ['note.required' => __('Write something first.')]);
        $this->lead?->record(LeadEventType::NOTE, $this->user(), ['text' => trim($this->note)]);
        $this->reset('note');
        $this->forget();
    }

    /** Accept a suggested match, only as it was suggested. */
    public function link(?int $clientId, ?int $contactId): void
    {
        $match = collect($this->matches)->first(fn (array $match): bool => $match['client']?->getKey() === $clientId && $match['contact']?->getKey() === $contactId);

        if ($match === null || $this->lead === null) {
            return;
        }

        $this->lead->update(['client_id' => $clientId, 'contact_id' => $contactId]);
        $this->lead->record(LeadEventType::LINKED, $this->user(), ['text' => implode(' · ', array_filter([$match['client']?->name, $match['contact']?->name]))]);
        $this->forget();
    }

    public function unlink(): void
    {
        if ($this->lead?->work_order_id === null) {
            $this->lead?->update(['client_id' => null, 'contact_id' => null]);
            $this->forget();
        }
    }

    public function delete(): void
    {
        abort_unless($this->user()->canDeleteOrders(), 403);

        $this->lead?->delete();
        $this->leadId = null;
        $this->forget();
    }

    #[On('work-order-created')]
    public function refreshLead(): void
    {
        $this->forget();
    }

    #[Computed]
    public function lead(): ?Lead
    {
        return $this->leadId === null ? null : Lead::query()
            ->with(['items.product', 'files', 'events.user', 'assignee', 'client', 'contact', 'workOrder'])
            ->find($this->leadId);
    }

    /**
     * @return LengthAwarePaginator<int, Lead>
     */
    #[Computed]
    public function leads(): LengthAwarePaginator
    {
        $status = LeadStatus::tryFrom($this->tab);

        return Lead::query()
            ->with(['items', 'client', 'assignee'])
            ->when($status !== null, fn ($query) => $query->where('status', $status), fn ($query) => $query->open())
            ->search($this->search)
            ->latest('submitted_at')->latest('id')
            ->paginate(30);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $counts = Lead::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total): int => (int) $total)->all();

        return ['open' => array_sum(array_intersect_key($counts, array_flip(array_column(LeadStatus::open(), 'value')))), ...$counts];
    }

    /**
     * @return list<array{client: ?Client, contact: ?Contact}>
     */
    #[Computed]
    public function matches(): array
    {
        return $this->lead === null || $this->lead->client_id !== null || $this->lead->contact_id !== null ? [] : app(LeadMatches::class)($this->lead);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function team(): Collection
    {
        return LeadAccess::team();
    }

    public function render(): View
    {
        return view('livewire.leads.leads-page')
            ->layout('components.layouts.app', ['title' => __('Leads').' - '.config('app.name')]);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function forget(): void
    {
        unset($this->lead, $this->leads, $this->counts, $this->matches);
    }

    private function authorizeAccess(): void
    {
        abort_unless(LeadAccess::allows(auth()->user()), 403);
    }
}
