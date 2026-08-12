<?php

namespace App\Models;

class Partner extends UuidModel
{
    protected function casts(): array
    {
        return ['sla' => 'array', 'contract_starts_at' => 'datetime', 'contract_ends_at' => 'datetime'];
    }
}
