<?php

namespace Modules\Laporan\Models\Concerns;

use Modules\Auth\Models\User;

trait InteractsWithFeedback
{
    public function getWaktuFeedbackAttribute()
    {
        return $this->created_at;
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'id_validator', 'id');
    }

    public function admin()
    {
        return $this->validator();
    }
}

