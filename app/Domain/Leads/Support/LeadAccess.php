<?php

namespace App\Domain\Leads\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who works leads, in one place.
 */
final class LeadAccess
{
    public static function allows(?User $user): bool
    {
        return $user !== null && $user->hasRole(UserRole::ADMIN, UserRole::COORDINATOR, UserRole::CUSTOMER_SERVICE, UserRole::SALES);
    }

    /**
     * The people a lead can be given to.
     *
     * @return Collection<int, User>
     */
    public static function team(): Collection
    {
        return User::query()->where('active', true)
            ->withAnyRole(UserRole::ADMIN, UserRole::COORDINATOR, UserRole::CUSTOMER_SERVICE, UserRole::SALES)
            ->orderBy('name')->get();
    }

    /**
     * The people a new lead alerts: sales and customer service, or the admins when there is nobody there.
     *
     * @return Collection<int, User>
     */
    public static function alerted(): Collection
    {
        $people = User::query()->where('active', true)->withAnyRole(UserRole::SALES, UserRole::CUSTOMER_SERVICE)->get();

        return $people->isNotEmpty() ? $people : User::query()->where('active', true)->withAnyRole(UserRole::ADMIN)->get();
    }
}
