<?php

namespace App\Services;

use App\Models\IntegrationEvent;
use App\Models\OutboxMessage;
use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemHealthService
{
    private const REQUIRED_SCHEMA = [
        'users' => ['id', 'company_id', 'branch_id', 'department_id', 'email', 'role', 'permissions', 'status', 'availability_status', 'max_active_conversations', 'two_factor_enabled', 'whatsapp_phone'],
        'companies' => ['id', 'name', 'code', 'status'],
        'branches' => ['id', 'company_id', 'name', 'code', 'status'],
        'departments' => ['id', 'company_id', 'branch_id', 'name', 'code', 'status'],
        'navigation_items' => ['id', 'company_id', 'section_key', 'label', 'sort_order', 'is_visible'],
        'managed_files' => ['id', 'company_id', 'path', 'mime_type', 'size_bytes', 'sha256'],
        'customers' => ['id', 'phone', 'marketing_consent', 'country', 'language', 'lifecycle_stage', 'tags'],
        'whatsapp_accounts' => ['id', 'provider', 'api_key', 'webhook_secret', 'status', 'last_send_at', 'last_webhook_at'],
        'whatsapp_groups' => ['id', 'company_id', 'whatsapp_account_id', 'group_jid', 'assistant_type', 'ai_assistant_id', 'group_type', 'project_id', 'auto_reply_enabled', 'allow_media_analysis'],
        'ai_function_assistants' => ['id', 'company_id', 'code', 'name', 'category', 'status'],
        'ai_projects' => ['id', 'company_id', 'code', 'name', 'status'],
        'ai_equipment' => ['id', 'company_id', 'project_id', 'code', 'name', 'status'],
        'ai_message_events' => ['id', 'company_id', 'ai_assistant_id', 'routing_reason', 'message_id', 'transcript', 'detected_language', 'detected_dialect', 'detected_tone', 'processing_status'],
        'project_daily_progress' => ['id', 'company_id', 'project_id', 'description', 'source_message_id'],
        'project_requirements' => ['id', 'company_id', 'project_id', 'description', 'status'],
        'project_issues' => ['id', 'company_id', 'project_id', 'description', 'status'],
        'project_tasks' => ['id', 'company_id', 'project_id', 'title', 'status', 'next_followup_at'],
        'maintenance_tickets' => ['id', 'ticket_number', 'company_id', 'equipment_id', 'fault_description', 'status'],
        'ai_knowledge_stores' => ['id', 'company_id', 'ai_assistant_id', 'provider', 'provider_store_id', 'status', 'last_synced_at'],
        'ai_knowledge_files' => ['id', 'company_id', 'ai_assistant_id', 'knowledge_store_id', 'title', 'document_type', 'local_file_path', 'status', 'request_id', 'processing_attempts'],
        'ai_conversation_threads' => ['id', 'company_id', 'ai_assistant_id', 'context_type', 'context_id', 'sender_phone', 'open_ticket_id', 'open_task_id', 'status'],
        'ai_action_approvals' => ['id', 'company_id', 'action_type', 'payload', 'status'],
        'conversations' => ['id', 'customer_id', 'whatsapp_account_id', 'status', 'category', 'unread_count', 'locked_by'],
        'whatsapp_templates' => ['id', 'company_id', 'meta_name', 'language', 'status'],
        'automation_flows' => ['id', 'company_id', 'trigger_type', 'steps', 'status'],
        'campaigns' => ['id', 'company_id', 'whatsapp_account_id', 'status', 'total_recipients', 'budget_halalas', 'spend_halalas'],
        'campaign_recipients' => ['id', 'campaign_id', 'customer_id', 'status'],
        'operational_alerts' => ['id', 'company_id', 'type', 'severity', 'resolved_at'],
        'backup_runs' => ['id', 'status', 'path', 'sha256'],
        'sales_opportunities' => ['id', 'company_id', 'customer_id', 'reference', 'stage', 'expected_value_halalas'],
        'sales_quotes' => ['id', 'company_id', 'opportunity_id', 'reference', 'status', 'total_halalas'],
        'sales_quote_items' => ['id', 'sales_quote_id', 'description', 'quantity', 'line_total_halalas'],
        'sales_orders' => ['id', 'company_id', 'opportunity_id', 'reference', 'status', 'total_halalas', 'paid_halalas'],
        'sales_invoices' => ['id', 'company_id', 'sales_order_id', 'reference', 'status', 'amount_halalas'],
        'approval_requests' => ['id', 'company_id', 'type', 'subject_type', 'subject_id', 'status'],
        'integration_connections' => ['id', 'company_id', 'provider', 'category', 'status'],
        'sales_follow_ups' => ['id', 'company_id', 'opportunity_id', 'scheduled_at', 'status'],
        'webhook_deliveries' => ['id', 'company_id', 'provider', 'event_type', 'status'],
        'messages' => ['id', 'conversation_id', 'provider_message_id', 'delivery_status'],
        'bookings' => ['id', 'customer_id', 'product_id', 'status'],
        'payments' => ['id', 'booking_id', 'provider_payment_id', 'status'],
        'outbox_messages' => ['id', 'whatsapp_account_id', 'provider_message_id', 'status', 'attempts'],
        'integration_events' => ['id', 'provider', 'whatsapp_account_id', 'external_event_id', 'status', 'next_attempt_at'],
        'jobs' => ['id', 'queue', 'attempts', 'available_at'],
        'failed_jobs' => ['id', 'uuid', 'failed_at'],
        'audit_logs' => ['id', 'action', 'entity_type', 'created_at'],
    ];

    public function snapshot(): array
    {
        $startedAt = microtime(true);
        $database = $this->database();
        $schemaReady = $database['reachable'] && $database['status'] === 'healthy';
        $queue = $schemaReady ? $this->queue() : $this->unavailableQueue();

        return [
            'status' => $this->overallStatus($database, $queue),
            'checkedAt' => now()->toIso8601String(),
            'durationMs' => (int) round((microtime(true) - $startedAt) * 1000),
            'database' => $database,
            'queue' => $queue,
            'channels' => $schemaReady ? $this->channels() : [],
        ];
    }

    private function database(): array
    {
        try {
            DB::select('select 1');
        } catch (\Throwable $e) {
            return [
                'status' => 'critical',
                'reachable' => false,
                'driver' => config('database.default'),
                'missingTables' => [],
                'missingColumns' => [],
                'error' => 'تعذر الاتصال بقاعدة البيانات',
            ];
        }

        $missingTables = [];
        $missingColumns = [];
        foreach (self::REQUIRED_SCHEMA as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missingTables[] = $table;

                continue;
            }
            $missing = array_values(array_filter($columns, fn (string $column) => ! Schema::hasColumn($table, $column)));
            if ($missing !== []) {
                $missingColumns[$table] = $missing;
            }
        }

        return [
            'status' => $missingTables === [] && $missingColumns === [] ? 'healthy' : 'critical',
            'reachable' => true,
            'driver' => config('database.default'),
            'missingTables' => $missingTables,
            'missingColumns' => $missingColumns,
            'migrationCount' => Schema::hasTable('migrations') ? DB::table('migrations')->count() : 0,
        ];
    }

    private function queue(): array
    {
        $pending = DB::table('jobs')->count();
        $failed = DB::table('failed_jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $oldestAgeSeconds = $oldest ? max(0, now()->timestamp - (int) $oldest) : 0;
        $stale = $oldestAgeSeconds > 300;
        $failedWebhooks = IntegrationEvent::query()
            ->where('provider', 'wasender')
            ->where('status', 'failed')
            ->count();

        return [
            'status' => $failed > 0 || $stale || $failedWebhooks > 0 ? 'warning' : 'healthy',
            'connection' => config('queue.default'),
            'pendingJobs' => $pending,
            'failedJobs' => $failed,
            'oldestJobAgeSeconds' => $oldestAgeSeconds,
            'workerLikelyStopped' => $stale,
            'pendingMessages' => OutboxMessage::query()->whereIn('status', ['pending', 'queued'])->count(),
            'failedMessages' => OutboxMessage::query()->where('status', 'failed')->count(),
            'failedWebhooks' => $failedWebhooks,
        ];
    }

    private function channels(): array
    {
        return WhatsappAccount::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (WhatsappAccount $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'provider' => $account->provider ?: 'meta',
                'status' => $account->status,
                'lastTestStatus' => $account->last_test_status,
                'lastTestAt' => $account->last_test_at?->toIso8601String(),
                'lastSendStatus' => $account->last_send_status,
                'lastSendAt' => $account->last_send_at?->toIso8601String(),
                'lastWebhookEvent' => $account->last_webhook_event,
                'lastWebhookAt' => $account->last_webhook_at?->toIso8601String(),
                'pendingMessages' => OutboxMessage::query()->where('whatsapp_account_id', $account->id)->whereIn('status', ['pending', 'queued'])->count(),
                'failedMessages' => OutboxMessage::query()->where('whatsapp_account_id', $account->id)->where('status', 'failed')->count(),
                'failedWebhooks' => IntegrationEvent::query()
                    ->where('provider', 'wasender')
                    ->where('whatsapp_account_id', $account->id)
                    ->where('status', 'failed')
                    ->count(),
            ])
            ->all();
    }

    private function unavailableQueue(): array
    {
        return [
            'status' => 'unknown',
            'connection' => config('queue.default'),
            'pendingJobs' => null,
            'failedJobs' => null,
            'oldestJobAgeSeconds' => null,
            'workerLikelyStopped' => null,
            'pendingMessages' => null,
            'failedMessages' => null,
            'failedWebhooks' => null,
        ];
    }

    private function overallStatus(array $database, array $queue): string
    {
        if ($database['status'] === 'critical') {
            return 'critical';
        }

        return $queue['status'] === 'warning' ? 'warning' : 'healthy';
    }
}
