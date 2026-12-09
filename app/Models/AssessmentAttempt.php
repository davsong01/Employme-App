<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentAttempt extends Model
{
    protected $fillable = ['assessment_id', 'user_id', 'attempt_number', 'status', 'started_at', 'submitted_at', 'completed_on', 'assessment_snapshot', 'answers', 'score', 'feedback', 'grade_revision', 'source_key', 'active_key', 'deadline_at', 'last_saved_at', 'answer_revision', 'submission_method', 'resit_grant_id', 'legacy_result_table', 'legacy_result_id'];

    protected $casts = [
        'assessment_snapshot' => 'array', 'answers' => 'array', 'score' => 'decimal:2',
        'started_at' => 'datetime', 'submitted_at' => 'datetime', 'completed_on' => 'date',
        'grade_revision' => 'integer', 'answer_revision' => 'integer', 'deadline_at' => 'datetime', 'last_saved_at' => 'datetime',
    ];

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scoreChanges()
    {
        return $this->hasMany(AssessmentScoreChange::class)->orderBy('revision');
    }
}
