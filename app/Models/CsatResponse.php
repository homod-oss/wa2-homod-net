<?php

namespace App\Models;

class CsatResponse extends UuidModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['score' => 'integer', 'created_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
