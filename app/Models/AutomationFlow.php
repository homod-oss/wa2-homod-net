<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class AutomationFlow extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['trigger_config' => 'array', 'steps' => 'array'];
    }
}
