<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class AiKnowledgeFile extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'revision' => 'integer',
            'processing_attempts' => 'integer',
            'queued_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'indexed_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'failed_at' => 'datetime',
            'provider_metadata' => 'array',
        ];
    }

    public function store()
    {
        return $this->belongsTo(AiKnowledgeStore::class, 'knowledge_store_id');
    }

    public function functionalAssistant()
    {
        return $this->belongsTo(AiFunctionAssistant::class, 'ai_assistant_id');
    }
}
