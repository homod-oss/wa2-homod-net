<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class AiFunctionAssistant extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'allowed_company_ids' => 'array', 'routing_keywords' => 'array', 'supported_intents' => 'array', 'confidence_threshold' => 'float', 'priority' => 'integer',
            'auto_reply_enabled' => 'boolean', 'allow_media_analysis' => 'boolean', 'allow_create_tasks' => 'boolean',
            'allow_create_tickets' => 'boolean', 'allow_progress_updates' => 'boolean', 'human_approval_required' => 'boolean',
        ];
    }

    public function knowledgeStores()
    {
        return $this->hasMany(AiKnowledgeStore::class, 'ai_assistant_id');
    }

    public function knowledgeFiles()
    {
        return $this->hasMany(AiKnowledgeFile::class, 'ai_assistant_id');
    }

    public function groups()
    {
        return $this->hasMany(WhatsappGroup::class, 'ai_assistant_id');
    }
}
