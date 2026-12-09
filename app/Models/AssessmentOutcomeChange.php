<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AssessmentOutcomeChange extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['context' => 'array', 'changed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Outcome history cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Outcome history cannot be deleted.'));
    }
}
