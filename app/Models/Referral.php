<?php

namespace App\Models;

class Referral extends UuidModel
{
    protected function casts(): array
    {
        return ['commission_halalas' => 'integer', 'attributed_at' => 'datetime', 'converted_at' => 'datetime'];
    }
}
