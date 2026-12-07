<?php

namespace App\Models\Workforce;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    use HasPublicUuid;

    protected $table = 'workforce_shifts';

    protected $fillable = ['user_id', 'starts_at', 'ends_at', 'timezone', 'status', 'notes', 'created_by'];
}
