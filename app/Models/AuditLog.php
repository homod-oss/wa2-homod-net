<?php

namespace App\Models;

class AuditLog extends UuidModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }
}
