<?php

namespace App\Livewire\Overview;

use App\Application\Delivery\Actions\AssignDeliverable;
use App\Application\Delivery\Actions\UpdateOverviewLineFields;
use App\Application\Delivery\Actions\UpdateWorkOrderOverviewFields;
use App\Application\Delivery\Data\OverviewFilters;
use App\Application\Delivery\Data\OverviewRow;
use App\Application\Delivery\Queries\OverviewQuery;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\WorkOrder;
use App\Enums\InstallationKind;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\InstallationType;
use App\Models\User;
use App\Support\TitleCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Gabriela's Excel-style screen: one line per work order with an accordion of its deliverables. Lines are plain rows
 * inside the "rows" island; scrolling appends the next 100 without touching the ones on screen. Cells save on their
 * own (renderless) and get back the line's fresh HTML, and every 30 seconds the screen asks which lines someone else
 * changed. Admin and coordinator only.
 */
class OverviewPage extends Component
{
    public const CHUNK = 100;

    public const TABS = OverviewQuery::TABS;

    /**
     * Columns in screen order: key => [label translation key, width in px, can be pinned].
     */
    public const COLUMNS = [
        'toggle' => ['', 28, false],
        'processed' => ['Processed', 100, true],
        'due' => ['Due date', 100, true],
        'number' => ['WO #', 84, true],
        'client' => ['Client', 220, true],
        'name' => ['Order name', 240, true],
        'designer' => ['Designer', 132, true],
        'production_note' => ['Prod./inst. note', 200, true],
        'estimate' => ['Est. / Inv.', 138, true],
        'email' => ['Email', 100, true],
        'installation' => ['Installation', 190, true],
        'checked' => ['Checked', 34, false],
        'delivery_note' => ['Delivery', 200, true],
        'status' => ['Status', 220, false],
    ];

    public const DEFAULT_PINS = ['number', 'client'];

    #[Url(as: 'tab')]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'wo')]
    public string $workOrderNumber = '';

    #[Url(as: 'client')]
    public ?int $clientId = null;

    #[Url(as: 'designer')]
    public ?int $assigneeId = null;

    #[Url(as: 'installation')]
    public string $installation = '';

    #[Url(as: 'review')]
    public string $review = '';

    #[Url(as: 'urgent')]
    public bool $urgent = false;

    #[Url(as: 'due')]
    public bool $withDueDate = false;

    /** The chunk the "rows" island renders: 1 on a full render, then 2, 3... as the list is scrolled. */
    public int $page = 1;

    /** Last time this screen looked for lines changed elsewhere. */
    public string $checkedAt = '';

    /** True only while loadMore renders the island in append mode: then just the new chunk is rendered. */
    protected bool $appending = false;

    public function mount(): void
    {
        $this->guard();
        $this->checkedAt = now()->toDateTimeString();

        // Old links used the toggles as tabs.
        if ($this->tab === 'urgent') {
            [$this->tab, $this->urgent] = ['all', true];
        } elseif ($this->tab === 'with_due_date') {
            [$this->tab, $this->withDueDate] = ['all', true];
        }
    }

    public function updating(string $property): void
    {
        if (! in_array($property, ['page', 'checkedAt'], true)) {
            $this->startOver();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $this->startOver();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'workOrderNumber', 'clientId', 'assigneeId', 'installation', 'review', 'urgent', 'withDueDate');
        $this->startOver();
    }

    public function clearFilter(string $filter): void
    {
        if (in_array($filter, ['search', 'workOrderNumber', 'clientId', 'assigneeId', 'installation', 'review', 'urgent', 'withDueDate'], true)) {
            $this->reset($filter);
            $this->startOver();
        }
    }

    /**
     * A new tab or filter shows its first 100 lines from the top.
     */
    private function startOver(): void
    {
        $this->page = 1;
        $this->dispatch('overview-start-over');
    }

    /**
     * The next 100 lines. Called with wire:island.append, so only they are rendered and sent.
     */
    public function loadMore(): void
    {
        if ($this->page * self::CHUNK < app(OverviewQuery::class)->run($this->filters(), 1)->total()) {
            $this->page++;
            $this->appending = true;
            unset($this->rows);
        }
    }

    /**
     * Every line loaded so far on a full render (a filter or tab change resets to the first 100); only the newest
     * chunk while scrolling appends it.
     *
     * @return LengthAwarePaginator<int, OverviewRow>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        return $this->appending
            ? app(OverviewQuery::class)->run($this->filters(), self::CHUNK, page: $this->page)
            : app(OverviewQuery::class)->run($this->filters(), $this->page * self::CHUNK);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function tabCounts(): array
    {
        return app(OverviewQuery::class)->tabCounts($this->filters());
    }

    public function filters(): OverviewFilters
    {
        return new OverviewFilters(
            tab: in_array($this->tab, self::TABS, true) ? $this->tab : 'all',
            search: filled($this->search) ? $this->search : null,
            workOrderNumber: filled($this->workOrderNumber) ? $this->workOrderNumber : null,
            clientId: $this->clientId,
            assigneeId: $this->assigneeId,
            installation: filled($this->installation) ? $this->installation : null,
            review: filled($this->review) ? $this->review : null,
            urgent: $this->urgent,
            withDueDate: $this->withDueDate,
        );
    }

    /**
     * Saves one cell. Work order columns go through UpdateWorkOrderOverviewFields, the per-line notes, dates, checkmark
     * and estimate review through UpdateOverviewLineFields (all deliverables, or one from the accordion).
     *
     * @return array{ok: bool, value?: mixed, message?: string, row?: string, detail?: string|null}
     */
    #[Renderless]
    public function saveField(int $workOrderId, string $field, mixed $value, ?int $deliverableId = null): array
    {
        $this->guard();
        $workOrder = WorkOrder::query()->findOrFail($workOrderId);

        return $this->attempt($workOrderId, function () use ($workOrder, $field, $value, $deliverableId): mixed {
            if (in_array($field, UpdateWorkOrderOverviewFields::FIELDS, true)) {
                $diff = app(UpdateWorkOrderOverviewFields::class)($workOrder, [$field => $value], Auth::user());

                return array_key_exists($field, $diff) ? $diff[$field]['new'] : $this->storedValue($workOrder->refresh(), $field);
            }

            $only = $deliverableId !== null ? Deliverable::query()->findOrFail($deliverableId) : null;
            $diff = app(UpdateOverviewLineFields::class)($workOrder, [$field => $value], Auth::user(), $only);

            return array_key_exists($field, $diff) ? $diff[$field]['new'] : $value;
        }, withDetail: $deliverableId !== null);
    }

    /**
     * Hands the open deliverables of the line (or one of them) to a designer, or clears the designer.
     *
     * @return array{ok: bool, message?: string, row?: string, detail?: string|null}
     */
    #[Renderless]
    public function assignDesigner(int $workOrderId, ?int $userId, ?int $deliverableId = null): array
    {
        $this->guard();
        $assignee = $userId !== null ? User::query()->designTeam()->findOrFail($userId) : null;
        $deliverables = Deliverable::query()
            ->where('work_order_id', $workOrderId)
            ->when($deliverableId !== null, fn ($query) => $query->whereKey($deliverableId))
            ->get()
            ->reject(fn (Deliverable $deliverable): bool => (bool) $deliverable->status?->isClosed());

        return $this->attempt($workOrderId, function () use ($deliverables, $assignee): null {
            $deliverables->each(fn (Deliverable $deliverable): bool => app(AssignDeliverable::class)($deliverable, $assignee, Auth::user()));

            return null;
        }, withDetail: true);
    }

    /**
     * The accordion of each line: its deliverables, rendered when it is opened.
     *
     * @param  list<int>  $workOrderIds
     * @return array<int, string>
     */
    #[Renderless]
    public function deliverables(array $workOrderIds): array
    {
        $this->guard();

        return collect($this->freshRows(array_slice(array_map('intval', $workOrderIds), 0, 300)))
            ->mapWithKeys(fn (OverviewRow $row): array => [$row->workOrder->getKey() => $this->detailHtml($row)])
            ->all();
    }

    /**
     * Lines among the loaded ones that someone saved since the last look, as fresh HTML. Renders nothing itself.
     *
     * @return array{rows: array<int, string>, total: int}
     */
    #[Renderless]
    public function checkForChanges(): array
    {
        $this->guard();
        $query = app(OverviewQuery::class);
        $since = $this->checkedAt;
        $this->checkedAt = now()->toDateTimeString();
        $changed = $query->changedSince($query->loadedIds($this->filters(), $this->page * self::CHUNK), $since);

        return [
            'rows' => collect($this->freshRows($changed))->mapWithKeys(fn (OverviewRow $row): array => [$row->workOrder->getKey() => $this->rowHtml($row)])->all(),
            'total' => $query->run($this->filters(), 1)->total(),
        ];
    }

    /**
     * The removable chips for the filters in use.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function activeFilters(): array
    {
        return array_filter([
            'search' => filled($this->search) ? '“'.$this->search.'”' : null,
            'workOrderNumber' => filled($this->workOrderNumber) ? __('WO').' '.$this->workOrderNumber : null,
            'clientId' => $this->clientId !== null ? ($this->clientOptions[$this->clientId] ?? null) : null,
            'assigneeId' => $this->assigneeId !== null ? ($this->designerOptions[$this->assigneeId] ?? null) : null,
            'installation' => match (true) {
                $this->installation === 'NONE' => __('Installation').': '.__('No info'),
                filled($this->installation) => __('Installation').': '.$this->installation,
                default => null,
            },
            'review' => match ($this->review) {
                'NONE' => __('Not reviewed'),
                'CS' => __('Reviewed by :name', ['name' => 'CS']),
                'CAMILA' => __('Reviewed by :name', ['name' => 'Camila']),
                default => null,
            },
            'urgent' => $this->urgent ? __('Urgent') : null,
            'withDueDate' => $this->withDueDate ? __('With due date') : null,
        ]);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function clientOptions(): array
    {
        return Client::query()->orderBy('name')->pluck('name', 'id')->map(fn (string $name): string => TitleCase::from($name))->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function designerOptions(): array
    {
        return User::query()->designTeam()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Active installation types with their colors and kind, for the cell pills and the picker.
     *
     * @return list<array{name: string, kind: ?string, style: string}>
     */
    #[Computed]
    public function installationTypes(): array
    {
        return InstallationType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (InstallationType $type): array => ['name' => (string) $type->name, 'kind' => $type->kind?->value, 'style' => $type->getInlineBadgeStyle()])
            ->all();
    }

    /**
     * The picker groups, in the order they read best.
     *
     * @return array<string, string>
     */
    public function installationGroups(): array
    {
        return [
            InstallationKind::FULFILLMENT->value => InstallationKind::FULFILLMENT->label(),
            InstallationKind::PRODUCER->value => InstallationKind::PRODUCER->label(),
            InstallationKind::HEADS_UP->value => InstallationKind::HEADS_UP->label(),
            '' => __('Other'),
        ];
    }

    public function render()
    {
        return view('livewire.overview-page.overview-page')
            ->layout('components.layouts.app', ['title' => __('Overview').' - '.config('app.name')]);
    }

    /**
     * Runs a save and answers with the line's fresh HTML (and its accordion), or the refusal.
     *
     * @return array{ok: bool, value?: mixed, message?: string, row?: string, detail?: string|null}
     */
    private function attempt(int $workOrderId, callable $save, bool $withDetail = false): array
    {
        try {
            $value = $save();
        } catch (WorkflowException $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        } catch (AuthorizationException) {
            return ['ok' => false, 'message' => __('You are not allowed to do this.')];
        }

        $row = $this->freshRows([$workOrderId])[0] ?? null;

        return [
            'ok' => true,
            'value' => $value,
            'row' => $row !== null ? $this->rowHtml($row) : null,
            'detail' => $row !== null && $withDetail ? $this->detailHtml($row) : null,
        ];
    }

    /**
     * @param  list<int>  $workOrderIds
     * @return list<OverviewRow>
     */
    private function freshRows(array $workOrderIds): array
    {
        if ($workOrderIds === []) {
            return [];
        }

        $filters = new OverviewFilters(tab: $this->tab === 'backlog' ? 'backlog' : 'all', workOrderIds: $workOrderIds);

        return app(OverviewQuery::class)->run($filters, count($workOrderIds))->items();
    }

    private function rowHtml(OverviewRow $row): string
    {
        return view('livewire.overview-page.partials.row', ['row' => $row, 'installationTypes' => $this->installationTypes])->render();
    }

    private function detailHtml(OverviewRow $row): string
    {
        return view('livewire.overview-page.partials.deliverables', ['row' => $row])->render();
    }

    private function storedValue(WorkOrder $workOrder, string $field): mixed
    {
        return $field === 'promised_date' ? $workOrder->promised_date?->toDateString() : $workOrder->{$field};
    }

    private function guard(): void
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->hasRole(UserRole::ADMIN, UserRole::COORDINATOR), 403);
    }
}
