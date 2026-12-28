<?php

namespace App\Domain\Leads\Models;

use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Enums\LostReason;
use App\Models\Client;
use App\Models\ClientLocation;
use App\Models\Contact;
use App\Models\User;
use App\Support\TitleCase;
use App\Support\TokenSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Someone who asked for a quote and is not a job yet. Nothing here touches companies, contacts or work
 * orders until a person links it or turns it into a work order.
 */
class Lead extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid', 'source', 'name', 'company', 'phone', 'email', 'language', 'message', 'status', 'lost_reason',
        'assignee_id', 'client_id', 'contact_id', 'work_order_id', 'form', 'consent', 'attribution',
        'drive_folder_id', 'submitted_at', 'contacted_at', 'closed_at',
    ];

    protected $attributes = ['status' => 'new', 'source' => 'website'];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'lost_reason' => LostReason::class,
            'consent' => 'boolean',
            'attribution' => 'array',
            'submitted_at' => 'datetime',
            'contacted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public static function digits(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return $digits === '' ? null : $digits;
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = ClientLocation::formatPhoneNumber($value) ?: null;
        $this->attributes['phone_digits'] = self::digits($value);
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $value)) ?: null;
    }

    /** What to call them: the company, their name, or what they left to be reached at. */
    public function displayName(): string
    {
        return TitleCase::from($this->client?->name) ?: ($this->company ?: ($this->name ?: ($this->phone ?: (string) $this->email)));
    }

    public function whatsappUrl(): ?string
    {
        $digits = (string) $this->phone_digits;

        return $digits === '' ? null : 'https://wa.me/'.(strlen($digits) === 10 ? '1'.$digits : $digits);
    }

    /** The products asked for, in one line. */
    public function summary(): string
    {
        return $this->items->map(fn (LeadItem $item): string => $item->headline())->implode(', ');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(LeadEventType $type, ?User $actor = null, array $data = []): LeadEvent
    {
        return $this->events()->create(['type' => $type, 'user_id' => $actor?->getKey(), 'data' => $data ?: null]);
    }

    /** @return HasMany<LeadItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LeadItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<LeadFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(LeadFile::class)->orderBy('key');
    }

    /** @return HasMany<LeadEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LeadEvent::class)->orderByDesc('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (LeadStatus $status): string => $status->value, LeadStatus::open()));
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return TokenSearch::apply(
            $query,
            $search,
            function (Builder $inner, string $term): Builder {
                $digits = (string) preg_replace('/\D/', '', $term);

                return $inner
                    ->where('name', 'like', $term)
                    ->orWhere('company', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('message', 'like', $term)
                    ->when(strlen($digits) >= 3, fn (Builder $q) => $q->orWhere('phone_digits', 'like', "%{$digits}%"))
                    ->orWhereHas('client', fn (Builder $q) => $q->where('name', 'like', $term))
                    ->orWhereHas('items', fn (Builder $q) => $q->where('name', 'like', $term));
            },
        );
    }
}
