<?php

namespace App\Domain\Leads\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A logo, photo or artwork sent with a lead. The bytes are in Google Drive; a row without a Drive id is
 * a file the website said it would send and that hasn't arrived yet.
 */
class LeadFile extends Model
{
    use HasFactory;

    protected $fillable = ['lead_id', 'key', 'label', 'name', 'mime_type', 'size', 'drive_file_id'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function hasArrived(): bool
    {
        return filled($this->drive_file_id);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
