<?php

namespace App\Models\Inbox;

use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Models\Channel\Channel;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundDelivery extends Model
{
    use HasPublicUuid;

    protected $fillable = [
        'message_id', 'channel_id', 'provider', 'idempotency_key', 'status',
        'attempt_count', 'max_attempts', 'next_attempt_at', 'started_at',
        'delivered_at', 'failed_at', 'provider_message_id', 'last_error_code',
        'last_error_message_safe', 'payload', 'response_metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => OutboundDeliveryStatus::class,
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'started_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'payload' => 'array',
            'response_metadata' => 'array',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
