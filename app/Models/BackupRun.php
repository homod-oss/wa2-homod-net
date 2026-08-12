<?php

namespace App\Models;

class BackupRun extends UuidModel
{
    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
