<?php

namespace App\Models;

class ApprovalRequest extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }
}
