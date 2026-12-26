<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WaacspMembershipApplication extends Model
{
    protected $guarded = [];

    protected $casts = [
        'program_ids' => 'array',
        'application_data' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
