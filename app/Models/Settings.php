<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    protected $guarded = [];
    protected $casts = ['assessment_email_settings' => 'array', 'site_access_settings' => 'object'];
    public function templateName(){
        return $this->belongsTo(Template::class, 'frontend_template');
    }
}
