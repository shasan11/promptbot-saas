<?php

namespace App\Models\Governance;

use App\Models\Customer\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact's export, anonymize or delete request.
 * Status: pending → processing → completed or rejected (failed on error).
 */
class PrivacyRequest extends Model
{
    public const TYPES = ['export', 'anonymize', 'delete'];

    protected $fillable = ['public_uuid', 'contact_id', 'type', 'status', 'requested_at', 'completed_at', 'notes', 'handled_by', 'export_path', 'export_expires_at', 'result', 'failure_reason'];

    protected $hidden = ['export_path'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
            'export_expires_at' => 'datetime',
            'result' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_uuid';
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function isErasure(): bool
    {
        return in_array($this->type, ['anonymize', 'delete'], true);
    }
}
