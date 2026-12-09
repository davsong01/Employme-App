<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AssessmentScoreChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['assessment_attempt_id', 'revision', 'previous_score', 'new_score', 'previous_feedback', 'new_feedback', 'actor_id', 'actor_name', 'actor_role', 'reason', 'changed_at', 'context'];

    protected $casts = ['previous_score' => 'decimal:2', 'new_score' => 'decimal:2', 'changed_at' => 'datetime', 'context' => 'array'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Score history cannot be edited.');
        });
        static::deleting(function () {
            throw new LogicException('Score history cannot be deleted.');
        });
    }

    public function attempt()
    {
        return $this->belongsTo(AssessmentAttempt::class, 'assessment_attempt_id');
    }
}
