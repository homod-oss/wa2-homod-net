<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class AiConversationThread extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function ticket()
    {
        return $this->belongsTo(MaintenanceTicket::class, 'open_ticket_id');
    }

    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'open_task_id');
    }

    public function functionalAssistant()
    {
        return $this->belongsTo(AiFunctionAssistant::class, 'ai_assistant_id');
    }
}
