<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Assessment extends Model
{
    protected $fillable = ['program_id', 'module_id', 'title', 'category', 'phase', 'delivery', 'max_score', 'published', 'legacy_key'];

    protected $casts = ['max_score' => 'decimal:2', 'published' => 'boolean'];

    public function program()
    {
        return $this->belongsTo(Program::class);
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function attempts()
    {
        return $this->hasMany(AssessmentAttempt::class);
    }
}
