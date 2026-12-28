<?php

namespace App\Domain\Leads\Models;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product of a lead, with what the visitor answered about it.
 */
class LeadItem extends Model
{
    use HasFactory;

    protected $fillable = ['lead_id', 'product_id', 'name', 'quantity', 'answers', 'said', 'position'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'quantity' => 'integer', 'position' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function headline(): string
    {
        return $this->quantity ? "{$this->name} × ".number_format($this->quantity) : $this->name;
    }

    /** The first answer to one of these keys. */
    public function answer(string ...$keys): ?string
    {
        foreach ($this->answers ?? [] as $answer) {
            if (in_array($answer['key'] ?? '', $keys, true) && filled($answer['value'] ?? null)) {
                return (string) $answer['value'];
            }
        }

        return null;
    }
}
