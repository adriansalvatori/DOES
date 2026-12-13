<?php

namespace App\Livewire\Today;

use App\Domain\Delivery\Support\Roles;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Today: one dashboard per role the viewer holds (tabs when there is more than one). People listed in
 * config('dashboard.role_preview_emails') can open any role's dashboard, as any person of that role, read-only.
 */
#[Layout('components.layouts.app')]
class TodayPage extends Component
{
    public const DASHBOARDS = ['admin', 'manager', 'designer', 'reviewer', 'customer_service', 'sales'];

    /** Dashboards about one person; the others are about the whole shop. */
    public const PERSONAL = ['designer', 'reviewer', 'customer_service'];

    #[Url(as: 'view')]
    public string $view = '';

    #[Url(as: 'person')]
    public ?int $personId = null;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);

        if (! in_array($this->view, $this->available, true)) {
            $this->view = $this->own[0] ?? '';
        }

        $this->settlePerson();
    }

    /**
     * The dashboards that belong to the viewer, in the order they read best.
     *
     * @return list<string>
     */
    #[Computed]
    public function own(): array
    {
        $viewer = auth()->user();

        return array_values(array_filter([
            $viewer->isAdmin() ? 'admin' : null,
            ! $viewer->isAdmin() && Roles::isManager($viewer) ? 'manager' : null,
            $viewer->designs() ? 'designer' : null,
            $viewer->is_reviewer ? 'reviewer' : null,
            $viewer->isCustomerService() ? 'customer_service' : null,
            $viewer->isSales() ? 'sales' : null,
        ]));
    }

    #[Computed]
    public function canPreview(): bool
    {
        return self::isPreviewer(auth()->user());
    }

    /**
     * Whether this person may open any role's dashboard read-only (config('dashboard.role_preview_emails')).
     */
    public static function isPreviewer(?User $user): bool
    {
        return $user !== null && in_array(mb_strtolower((string) $user->email), array_map('mb_strtolower', config('dashboard.role_preview_emails', [])), true);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function available(): array
    {
        if ($this->canPreview) {
            return self::DASHBOARDS;
        }

        // Managers can look at any designer's day, read-only.
        return Roles::isManager(auth()->user()) && ! in_array('designer', $this->own, true) ? [...$this->own, 'designer'] : $this->own;
    }

    /**
     * Previewing someone else's view: everything is read-only.
     */
    #[Computed]
    public function previewing(): bool
    {
        if (! in_array($this->view, $this->own, true)) {
            return $this->view !== '';
        }

        return in_array($this->view, self::PERSONAL, true) && $this->personId !== null && $this->personId !== auth()->id();
    }

    /**
     * People who can be picked for a personal dashboard.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        if (! in_array($this->view, self::PERSONAL, true)) {
            return collect();
        }

        $viewer = auth()->user();
        $candidates = match ($this->view) {
            'designer' => User::query()->designTeam()->orderBy('name')->get(),
            'reviewer' => User::query()->where('active', true)->where('is_reviewer', true)->orderBy('name')->get(),
            'customer_service' => User::query()->where('active', true)->where(fn ($query) => $query->where('role', UserRole::CUSTOMER_SERVICE->value)->orWhereJsonContains('roles', UserRole::CUSTOMER_SERVICE->value))->orderBy('name')->get(),
            default => collect(),
        };

        if ($this->canPreview) {
            return $candidates;
        }

        // Managers may look at a designer's day; everyone else sees their own.
        return $this->view === 'designer' && Roles::isManager($viewer) ? $candidates : $candidates->where('id', $viewer->getKey())->values();
    }

    public function show(string $view): void
    {
        $this->view = in_array($view, $this->available, true) ? $view : ($this->own[0] ?? '');
        $this->personId = null;
        unset($this->people, $this->previewing);
        $this->settlePerson();
    }

    public function pickPerson(?int $personId): void
    {
        $this->personId = $personId;
        unset($this->previewing);
        $this->settlePerson();
    }

    public function render()
    {
        return view('livewire.today.today-page', ['today' => now()]);
    }

    /**
     * A personal dashboard always has a person: the viewer when it is theirs, else the first one listed.
     */
    private function settlePerson(): void
    {
        if (! in_array($this->view, self::PERSONAL, true)) {
            $this->personId = null;

            return;
        }

        $allowed = $this->people->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $mine = in_array($this->view, $this->own, true) ? auth()->id() : null;

        if ($this->personId === null || (! in_array($this->personId, $allowed, true) && $this->personId !== $mine)) {
            $this->personId = $mine ?? ($allowed[0] ?? auth()->id());
        }

        unset($this->previewing);
    }
}
