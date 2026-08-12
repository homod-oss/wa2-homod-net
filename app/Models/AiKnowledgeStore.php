<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class AiKnowledgeStore extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'file_counts' => 'array',
            'usage_bytes' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function files()
    {
        return $this->hasMany(AiKnowledgeFile::class, 'knowledge_store_id');
    }

    public function functionalAssistant()
    {
        return $this->belongsTo(AiFunctionAssistant::class, 'ai_assistant_id');
    }
}
