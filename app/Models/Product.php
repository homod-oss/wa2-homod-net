<?php

namespace App\Models;

class Product extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['price_halalas' => 'integer', 'cost_halalas' => 'integer', 'daily_capacity' => 'integer', 'tax_rate' => 'decimal:2', 'is_tax_inclusive' => 'boolean', 'metadata' => 'array'];
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
