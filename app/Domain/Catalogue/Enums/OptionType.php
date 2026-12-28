<?php

namespace App\Domain\Catalogue\Enums;

/**
 * How the website asks for a product option. The values are part of the website's feed.
 */
enum OptionType: string
{
    case CHOICE = 'choice';
    case MULTI = 'multi';
    case QUANTITY = 'quantity';
    case COLOUR = 'colour';
    case SIZE = 'size';
    case TEXT = 'text';
    case LONG = 'long';
    case DATE = 'date';
    case FILES = 'files';

    public function label(): string
    {
        return __('enums.option_type.'.$this->value);
    }

    public function hasChoices(): bool
    {
        return in_array($this, [self::CHOICE, self::MULTI, self::QUANTITY, self::COLOUR], true);
    }
}
