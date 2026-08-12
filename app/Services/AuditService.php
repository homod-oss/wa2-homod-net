<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditService
{
    public function record(Request $request, string $action, string $entityType, Model|string|null $entity = null, array $metadata = []): AuditLog
    {
        $user = $request->user();

        return AuditLog::query()->create([
            'actor_type' => $user ? 'user' : 'system', 'actor_id' => $user?->id, 'actor_email' => $user?->email,
            'action' => $action, 'entity_type' => $entityType, 'entity_id' => $entity instanceof Model ? $entity->getKey() : $entity,
            'request_id' => $request->header('X-Request-Id'), 'ip_address' => $request->ip(), 'metadata' => $metadata,
        ]);
    }
}
