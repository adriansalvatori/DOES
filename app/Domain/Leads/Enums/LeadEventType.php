<?php

namespace App\Domain\Leads\Enums;

enum LeadEventType: string
{
    case RECEIVED = 'received';
    case STATUS = 'status';
    case ASSIGNED = 'assigned';
    case LINKED = 'linked';
    case NOTE = 'note';
    case CONVERTED = 'converted';

    public function label(): string
    {
        return __('enums.lead_event.'.$this->value);
    }
}
