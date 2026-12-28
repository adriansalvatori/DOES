<?php

namespace App\Domain\Catalogue\Models;

use App\Domain\Catalogue\Enums\OptionType;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a customer chooses about a product (quantity, sides, size), asked by the website's quote form.
 */
class ProductOption extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'key', 'type', 'label', 'label_es', 'help', 'help_es', 'choices', 'is_required', 'ask_when', 'position',
    ];

    protected function casts(): array
    {
        return ['type' => OptionType::class, 'choices' => 'array', 'is_required' => 'boolean', 'position' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
