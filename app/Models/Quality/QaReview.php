<?php

namespace App\Models\Quality;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class QaReview extends Model
{
    use HasPublicUuid;

    protected $fillable = ['qa_scorecard_id', 'resource_type', 'resource_id', 'agent_id', 'reviewer_id', 'scores', 'total_score', 'feedback', 'status', 'reviewed_at'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'reviewed_at' => 'datetime'];
    }
}
