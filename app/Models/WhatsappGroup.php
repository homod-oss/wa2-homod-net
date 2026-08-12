<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class WhatsappGroup extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'assistant_enabled' => 'boolean',
            'auto_reply_enabled' => 'boolean',
            'private_followup_enabled' => 'boolean',
            'allow_create_tasks' => 'boolean',
            'allow_create_tickets' => 'boolean',
            'allow_progress_updates' => 'boolean',
            'allow_media_analysis' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    public function whatsappAccount()
    {
        return $this->belongsTo(WhatsappAccount::class);
    }

    public function functionalAssistant()
    {
        return $this->belongsTo(AiFunctionAssistant::class, 'ai_assistant_id');
    }
}
