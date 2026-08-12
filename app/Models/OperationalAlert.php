<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class OperationalAlert extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
