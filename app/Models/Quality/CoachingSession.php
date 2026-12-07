<?php

namespace App\Models\Quality;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class CoachingSession extends Model
{
    use HasPublicUuid;

    protected $fillable = ['agent_id', 'coach_id', 'qa_review_id', 'title', 'notes', 'action_items', 'scheduled_at', 'completed_at'];

    protected function casts(): array
    {
        return ['action_items' => 'array', 'scheduled_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
