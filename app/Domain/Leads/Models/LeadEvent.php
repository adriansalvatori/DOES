<?php

namespace App\Domain\Leads\Models;

use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Enums\LostReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened to a lead, for its history. Statuses are stored as codes and read in the reader's language.
 */
class LeadEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['lead_id', 'user_id', 'type', 'data'];

    protected function casts(): array
    {
        return ['type' => LeadEventType::class, 'data' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function detail(): string
    {
        $data = $this->data ?? [];

        if ($this->type === LeadEventType::STATUS) {
            $line = (LeadStatus::tryFrom((string) ($data['from'] ?? ''))?->label() ?? '').' → '.(LeadStatus::tryFrom((string) ($data['to'] ?? ''))?->label() ?? '');
            $reason = LostReason::tryFrom((string) ($data['reason'] ?? ''))?->label();

            return $reason === null ? $line : "{$line}: {$reason}";
        }

        return (string) ($data['text'] ?? '');
    }
}
