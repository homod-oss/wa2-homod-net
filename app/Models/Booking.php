<?php

namespace App\Models;

class Booking extends UuidModel
{
    protected function casts(): array
    {
        return ['scheduled_date' => 'date:Y-m-d', 'completed_at' => 'datetime', 'certificate_notified_at' => 'datetime', 'amount_halalas' => 'integer'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
