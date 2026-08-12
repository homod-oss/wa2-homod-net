<?php

namespace App\Models;

class KnowledgeArticle extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['version' => 'integer', 'approved_at' => 'datetime'];
    }
}
