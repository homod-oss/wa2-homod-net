<?php

namespace App\Models;

class Lead extends UuidModel
{
    protected function casts(): array
    {
        return ['expected_value_halalas' => 'integer', 'next_action_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
