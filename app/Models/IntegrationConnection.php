<?php

namespace App\Models;

class IntegrationConnection extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['encrypted_config' => 'encrypted:array', 'last_tested_at' => 'datetime'];
    }

    protected $hidden = ['encrypted_config', 'webhook_secret_ref'];
}
