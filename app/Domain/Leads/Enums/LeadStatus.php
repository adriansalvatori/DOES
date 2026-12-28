<?php

namespace App\Domain\Leads\Enums;

enum LeadStatus: string
{
    case NEW = 'new';
    case CONTACTED = 'contacted';
    case QUOTED = 'quoted';
    case WON = 'won';
    case LOST = 'lost';

    public function label(): string
    {
        return __('enums.lead_status.'.$this->value);
    }

    /** Color carries health only: a new lead is waiting for us, a won one is done. */
    public function tone(): string
    {
        return match ($this) {
            self::NEW => 'warn',
            self::CONTACTED, self::QUOTED => 'info',
            self::WON => 'ok',
            self::LOST => 'neutral',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::NEW, self::CONTACTED, self::QUOTED];
    }
}
