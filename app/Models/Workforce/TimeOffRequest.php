<?php

namespace App\Models\Workforce;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class TimeOffRequest extends Model
{
    use HasPublicUuid;

    protected $fillable = ['user_id', 'starts_on', 'ends_on', 'type', 'status', 'reason', 'reviewed_by', 'reviewed_at'];
}
