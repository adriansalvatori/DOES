<?php

namespace App\Enums;

/**
 * What an installation tag says about a work order: how it reaches the client (one per work order, it is the
 * fulfillment method), who makes it (Kudos or a vendor), or a heads-up for the delivery team.
 */
enum InstallationKind: string
{
    case FULFILLMENT = 'fulfillment';
    case PRODUCER = 'producer';
    case HEADS_UP = 'heads_up';

    public function label(): string
    {
        return __('enums.installation_kind.'.$this->value);
    }
}
