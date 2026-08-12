<?php

namespace App\Models;

class AssistantSetting extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['max_words' => 'integer', 'max_sentences' => 'integer', 'allowed_topics' => 'array', 'blocked_topics' => 'array', 'handoff_enabled' => 'boolean', 'whatsapp_enabled' => 'boolean', 'groups_enabled' => 'boolean', 'confidence_threshold' => 'integer'];
    }
}
