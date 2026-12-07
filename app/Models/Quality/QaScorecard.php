<?php

namespace App\Models\Quality;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QaScorecard extends Model
{
    use HasPublicUuid, SoftDeletes;

    protected $fillable = ['name', 'criteria', 'passing_score', 'active', 'series_uuid', 'version'];

    protected function casts(): array
    {
        return ['criteria' => 'array', 'active' => 'boolean', 'version' => 'integer'];
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($versions) => $versions->selectRaw('1')->from('qa_scorecards as newer')
            ->whereColumn('newer.series_uuid', 'qa_scorecards.series_uuid')
            ->whereColumn('newer.version', '>', 'qa_scorecards.version'));
    }
}
