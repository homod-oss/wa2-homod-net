<?php

namespace App\Models;

class Payment extends UuidModel
{
    protected function casts(): array
    {
        return ['amount_halalas' => 'integer', 'paid_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
