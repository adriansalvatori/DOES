<?php

namespace App\Domain\Leads\Enums;

enum LostReason: string
{
    case PRICE = 'price';
    case NO_ANSWER = 'no_answer';
    case NOT_A_FIT = 'not_a_fit';
    case DUPLICATE = 'duplicate';
    case SPAM = 'spam';
    case OTHER = 'other';

    public function label(): string
    {
        return __('enums.lost_reason.'.$this->value);
    }
}
