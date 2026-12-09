<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentResitGrant extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function attempt()
    {
        return $this->belongsTo(AssessmentAttempt::class);
    }

    public function getStateAttribute(): string
    {
        if ($this->revoked_at) {
            return 'revoked';
        }
        if ($this->consumed_at) {
            return 'completed';
        }
        if ($this->expires_at && now()->gte($this->expires_at)) {
            return 'expired';
        }

        return $this->attempt_id ? ($this->delivery === 'offline' ? 'awaiting_assessment' : 'in_progress') : 'authorized';
    }
}
