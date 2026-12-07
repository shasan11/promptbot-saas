<?php

namespace App\Models\Reporting;

use App\Models\Concerns\HasPublicUuid;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedReport extends Model
{
    use HasPublicUuid;

    protected $fillable = ['name', 'report_type', 'filters', 'columns', 'schedule', 'recipients', 'created_by'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'columns' => 'array', 'recipients' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
