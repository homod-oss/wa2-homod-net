<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class WhatsappAccount extends UuidModel
{
    use BelongsToCompany;

    protected $hidden = ['app_secret', 'api_key', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'app_secret' => 'encrypted',
            'api_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'is_default' => 'boolean',
            'assistant_enabled' => 'boolean',
            'last_test_at' => 'datetime',
            'last_send_at' => 'datetime',
            'last_webhook_at' => 'datetime',
        ];
    }
}
