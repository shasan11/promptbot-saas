<?php

namespace App\Models\Developer;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class OutboundWebhook extends Model
{
    use HasPublicUuid;

    protected $fillable = ['name', 'url', 'events', 'secret_encrypted', 'active', 'created_by'];

    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'events' => 'array'];
    }
}
