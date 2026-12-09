<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentOutcome extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['policy' => 'latest', 'revision' => 0];

    protected $casts = ['revision' => 'integer', 'selected_attempt_id' => 'integer'];

    public function selectedAttempt()
    {
        return $this->belongsTo(AssessmentAttempt::class, 'selected_attempt_id');
    }

    public function changes()
    {
        return $this->hasMany(AssessmentOutcomeChange::class)->orderBy('revision');
    }
}
