<?php

namespace App\Models\Ticketing;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ticket_id', 'comment_id', 'uploaded_by', 'original_name', 'stored_path', 'mime_type', 'size_bytes', 'sha256', 'is_internal',
    ];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Not Number::fileSize(), which needs the intl extension. */
    public function size(): string
    {
        return $this->size_bytes < 1048576 ? max(1, round($this->size_bytes / 1024)).' KB' : round($this->size_bytes / 1048576, 1).' MB';
    }
}
