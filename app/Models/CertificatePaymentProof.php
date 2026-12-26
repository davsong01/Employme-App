<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CertificatePaymentProof extends Model
{
    protected $guarded = [];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function program() { return $this->belongsTo(Program::class); }
    public function reviewer() { return $this->belongsTo(Admin::class, 'reviewed_by'); }
}
