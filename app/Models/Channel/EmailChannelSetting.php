<?php

namespace App\Models\Channel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailChannelSetting extends Model
{
    protected $fillable = ['channel_id', 'inbox_address', 'incoming_provider', 'outgoing_provider', 'from_name', 'reply_to_address', 'capture_cc', 'capture_bcc', 'strip_quoted_replies', 'imap_mailbox', 'imap_last_uid', 'imap_uid_validity', 'imap_last_synced_at', 'imap_last_error'];
    protected function casts(): array { return ['capture_cc' => 'boolean', 'capture_bcc' => 'boolean', 'strip_quoted_replies' => 'boolean', 'imap_last_uid' => 'integer', 'imap_uid_validity' => 'integer', 'imap_last_synced_at' => 'datetime']; }
    public function channel(): BelongsTo { return $this->belongsTo(Channel::class); }
}
