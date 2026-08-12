<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConversationAssignmentService
{
    public function assign(Conversation $conversation, ?string $department = null): ?User
    {
        return DB::transaction(function () use ($conversation, $department) {
            $candidates = User::query()
                ->where('company_id', $conversation->company_id)
                ->where('status', 'active')
                ->where('availability_status', 'available')
                ->when($department, fn ($q) => $q->where('department', $department))
                ->withCount(['assignedConversations as active_conversations_count' => fn ($q) => $q->whereNotIn('status', ['resolved', 'closed'])])
                ->orderBy('last_assigned_at')
                ->orderBy('active_conversations_count')
                ->lockForUpdate()
                ->get()
                ->first(fn ($u) => $u->active_conversations_count < $u->max_active_conversations);

            if (! $candidates) {
                return null;
            }
            $conversation->update(['assigned_user_id' => $candidates->id, 'mode' => 'human', 'status' => 'open']);
            $candidates->forceFill(['last_assigned_at' => now()])->save();

            return $candidates;
        });
    }
}
