<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class WhatsappTemplate extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['variables' => 'array'];
    }
}
