<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'attachments' => 'array',
        'errors' => 'array',
        'sent_at' => 'datetime',
    ];
}
