<?php

namespace App\Domain\Catalogue\Enums;

/**
 * The drawing the website shows a visitor's logo on. The values are the website's own surfaces.
 */
enum LogoPreview: string
{
    case CARD = 'card';
    case POSTCARD = 'postcard';
    case TRIFOLD = 'trifold';
    case FOLDER = 'folder';
    case TOTE = 'tote';
    case TUBE = 'tube';
    case TENT = 'tent';
    case FLAG = 'flag';
    case ROLLUP = 'rollup';
    case AFRAME = 'aframe';
    case YARD = 'yard';
    case TABLECLOTH = 'tablecloth';
    case LIGHTBOX = 'lightbox';
    case GLASS = 'glass';
    case WALL = 'wall';
    case VAN = 'van';

    public function label(): string
    {
        return __('enums.logo_preview.'.$this->value);
    }
}
