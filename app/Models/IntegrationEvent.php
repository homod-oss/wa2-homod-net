<?php

namespace App\Models;

class IntegrationEvent extends UuidModel
{
    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'processed_at' => 'datetime', 'next_attempt_at' => 'datetime'];
    }
}
