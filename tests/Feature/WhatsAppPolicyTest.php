<?php

namespace Tests\Feature;

use App\Jobs\ProcessAiOperationsMessage;
use App\Jobs\ReplyToWhatsAppWithAssistant;
use App\Jobs\SendWhatsAppMessage;
use App\Models\AssistantSetting;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\IntegrationEvent;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WhatsAppPolicyTest extends TestCase
{
    private function account(): WhatsappAccount
    {
        return WhatsappAccount::query()->create(['name' => 'خدمة العملاء', 'department' => 'customer_service', 'phone_number' => '+966500000000', 'phone_number_id' => '100001', 'status' => 'active', 'is_default' => true]);
    }

    private function enableAssistant(WhatsappAccount $account, bool $groups = false): void
    {
        $account->update(['assistant_enabled' => true]);
        AssistantSetting::query()->updateOrCreate(['company_id' => $account->company_id], [
            'display_name' => 'مساعد واتساب', 'tone' => 'friendly_professional', 'max_words' => 90,
            'max_sentences' => 5, 'allowed_topics' => ['الحجز', 'الدفع'], 'blocked_topics' => [],
            'handoff_enabled' => true, 'whatsapp_enabled' => true, 'groups_enabled' => $groups,
            'confidence_threshold' => 75, 'fallback_message' => 'سأحوّلك إلى أحد الزملاء.', 'status' => 'active',
        ]);
    }

    public function test_marketing_requires_explicit_consent_and_approved_template(): void
    {
        $account = $this->account();
        Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001', 'marketing_consent' => false]);
        $this->expectException(ValidationException::class);
        app(WhatsAppService::class)->queue(['to' => '+966500000001', 'purpose' => 'marketing', 'campaignName' => 'حملة', 'templateName' => 'offer_ar', 'whatsappAccountId' => $account->id]);
    }

    public function test_consented_marketing_can_be_queued(): void
    {
        $account = $this->account();
        Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001', 'marketing_consent' => true]);
        $message = app(WhatsAppService::class)->queue(['to' => '+966500000001', 'purpose' => 'marketing', 'campaignName' => 'حملة', 'templateName' => 'offer_ar', 'templateParameters' => ['عميل'], 'whatsappAccountId' => $account->id]);
        $this->assertSame('pending', $message->status);
        $this->assertSame('marketing', $message->purpose);
    }

    public function test_free_form_message_requires_open_24_hour_window(): void
    {
        $account = $this->account();
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->create(['customer_id' => $customer->id, 'channel' => 'whatsapp', 'status' => 'open', 'department' => 'customer_service', 'whatsapp_account_id' => $account->id, 'whatsapp_window_expires_at' => now()->subMinute()]);
        $this->expectException(ValidationException::class);
        app(WhatsAppService::class)->queue(['to' => $customer->phone, 'purpose' => 'service', 'body' => 'أهلًا', 'conversationId' => $conversation->id, 'whatsappAccountId' => $account->id]);
    }

    public function test_wasender_service_reply_does_not_require_meta_template_after_24_hours(): void
    {
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'api_key' => str_repeat('a', 64)]);
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->create([
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'department' => 'customer_service',
            'whatsapp_account_id' => $account->id,
            'whatsapp_window_expires_at' => now()->subDay(),
        ]);

        $outbox = app(WhatsAppService::class)->queue([
            'to' => $customer->phone,
            'purpose' => 'service',
            'body' => 'أهلًا بك',
            'conversationId' => $conversation->id,
            'whatsappAccountId' => $account->id,
        ]);

        $this->assertSame('text', $outbox->kind);
        $this->assertSame('pending', $outbox->status);
    }

    public function test_manual_wasender_reply_stops_assistant_and_sends_plain_text_without_templates(): void
    {
        Queue::fake();
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'api_key' => str_repeat('a', 64)]);
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $employee = User::factory()->create(['company_id' => $customer->company_id, 'role' => 'customer_service', 'department' => 'customer_service']);
        $conversation = Conversation::query()->create([
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'mode' => 'bot',
            'department' => 'customer_service',
            'whatsapp_account_id' => $account->id,
            'whatsapp_window_expires_at' => now()->subDays(3),
        ]);

        $this->actingAs($employee)
            ->postJson('/api/admin/conversations/'.$conversation->id.'/messages', ['message' => 'رد الموظف'])
            ->assertCreated()
            ->assertJsonPath('conversation.mode', 'human');

        $this->assertDatabaseHas('outbox_messages', [
            'conversation_id' => $conversation->id,
            'kind' => 'text',
            'sender_type' => 'agent',
            'body' => 'رد الموظف',
        ]);
        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'mode' => 'human',
            'assigned_user_id' => $employee->id,
        ]);
        Queue::assertPushed(SendWhatsAppMessage::class);
        Queue::assertNotPushed(ReplyToWhatsAppWithAssistant::class);
    }

    public function test_ready_reply_is_not_ai_and_keeps_the_assistant_active(): void
    {
        Queue::fake();
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'api_key' => str_repeat('a', 64), 'assistant_enabled' => true]);
        $customer = Customer::query()->create(['name' => 'مشرف الموقع', 'phone' => '+966500000002']);
        $employee = User::factory()->create(['company_id' => $customer->company_id, 'role' => 'customer_service', 'department' => 'customer_service']);
        $conversation = Conversation::query()->create([
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'mode' => 'human',
            'department' => 'customer_service',
            'whatsapp_account_id' => $account->id,
        ]);

        $this->actingAs($employee)
            ->postJson('/api/admin/conversations/'.$conversation->id.'/messages', [
                'message' => 'طلبات الصيانة الوقائية والتصحيحية',
                'keepAssistantActive' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('conversation.mode', 'bot');

        $this->assertDatabaseHas('outbox_messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'body' => 'طلبات الصيانة الوقائية والتصحيحية',
        ]);
        $this->assertDatabaseHas('conversations', ['id' => $conversation->id, 'mode' => 'bot']);
        Queue::assertPushed(SendWhatsAppMessage::class);
    }

    public function test_first_private_equipment_fault_routes_to_ai_operations_instead_of_generic_assistant(): void
    {
        Queue::fake();
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('a', 64),
            'webhook_secret' => 'wasender-operations-router-secret',
            'assistant_enabled' => true,
        ]);
        $this->enableAssistant($account);

        $this->withHeader('X-Webhook-Signature', 'wasender-operations-router-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, [
                'event' => 'messages.received',
                'timestamp' => 900,
                'data' => [
                    'messages' => [[
                        'key' => ['id' => 'INBOUND-EQUIPMENT-FAULT-1', 'fromMe' => false, 'cleanedSenderPn' => '966500000003'],
                        'messageBody' => 'معدة معطلة في الموقع',
                    ]],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('processed', 1);

        Queue::assertPushed(ProcessAiOperationsMessage::class, fn ($job) => $job->messageId === Message::query()->where('provider_message_id', 'INBOUND-EQUIPMENT-FAULT-1')->value('id'));
        Queue::assertNotPushed(ReplyToWhatsAppWithAssistant::class);
    }

    public function test_recent_inbound_message_repairs_stale_window_and_allows_reply(): void
    {
        $account = $this->account();
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->create([
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'department' => 'customer_service',
            'whatsapp_account_id' => $account->id,
            'whatsapp_window_expires_at' => now()->subDay(),
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'sender_type' => 'customer',
            'body' => 'رسالة حديثة',
            'delivery_status' => 'received',
        ]);

        $outbox = app(WhatsAppService::class)->queue([
            'to' => $customer->phone,
            'purpose' => 'service',
            'body' => 'أهلًا بك',
            'conversationId' => $conversation->id,
            'whatsappAccountId' => $account->id,
        ]);

        $this->assertSame('text', $outbox->kind);
        $this->assertTrue($conversation->fresh()->whatsapp_window_expires_at->isFuture());
        $this->assertNotNull($conversation->fresh()->last_customer_message_at);
    }

    public function test_opt_out_phrases_are_exact_and_detected(): void
    {
        $service = app(WhatsAppService::class);
        $this->assertTrue($service->isOptOut('إلغاء'));
        $this->assertTrue($service->isOptOut('STOP'));
        $this->assertFalse($service->isOptOut('أريد إلغاء موعدي فقط'));
    }

    public function test_meta_signature_is_verified(): void
    {
        config(['services.whatsapp.app_secret' => 'secret']);
        $payload = '{"entry":[]}';
        $signature = 'sha256='.hash_hmac('sha256', $payload, 'secret');
        $this->call('POST', '/api/whatsapp/webhook', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk()->assertJsonPath('processed', 0);
    }

    public function test_admin_can_save_meta_app_credentials_without_disclosing_the_secret(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->account();
        $secret = '0123456789abcdef0123456789abcdef';

        $response = $this->actingAs($admin)->patchJson('/api/admin/whatsapp-numbers/'.$account->id, [
            'appKey' => '123456789012345',
            'appSecret' => $secret,
        ]);

        $response->assertOk()
            ->assertJsonPath('number.appKey', '123456789012345')
            ->assertJsonPath('number.appSecretConfigured', true)
            ->assertJsonMissing(['appSecret' => $secret]);
        $this->assertSame($secret, $account->fresh()->app_secret);
        $this->assertNotSame($secret, DB::table('whatsapp_accounts')->where('id', $account->id)->value('app_secret'));
        $this->assertStringNotContainsString($secret, (string) DB::table('audit_logs')->latest('created_at')->value('metadata'));
    }

    public function test_system_admin_can_reveal_saved_meta_credentials_after_password_confirmation(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->account();
        $secret = '0123456789abcdef0123456789abcdef';
        $account->update(['app_id' => '123456789012345', 'app_secret' => $secret]);

        $response = $this->actingAs($admin)->postJson('/api/admin/integrations/whatsapp-meta/reveal', [
            'currentPassword' => 'password',
            'whatsappAccountId' => $account->id,
        ]);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('appKey', '123456789012345')
            ->assertJsonPath('appSecret', $secret)
            ->assertJsonPath('expiresInSeconds', 60);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'whatsapp_meta_credentials.revealed',
            'entity_id' => $account->id,
        ]);
        $this->assertStringNotContainsString($secret, (string) DB::table('audit_logs')->latest('created_at')->value('metadata'));
    }

    public function test_meta_secret_reveal_rejects_an_incorrect_password(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->account();
        $account->update(['app_secret' => '0123456789abcdef0123456789abcdef']);

        $this->actingAs($admin)->postJson('/api/admin/integrations/whatsapp-meta/reveal', [
            'currentPassword' => 'incorrect-password',
            'whatsappAccountId' => $account->id,
        ])->assertUnprocessable()->assertJsonPath('message', 'كلمة المرور الحالية غير صحيحة');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'whatsapp_meta_credentials.revealed']);
    }

    public function test_non_admin_cannot_reveal_meta_app_secret(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'department' => 'management']);
        $account = $this->account();
        $account->update(['app_secret' => '0123456789abcdef0123456789abcdef']);

        $this->actingAs($manager)->postJson('/api/admin/integrations/whatsapp-meta/reveal', [
            'currentPassword' => 'password',
            'whatsappAccountId' => $account->id,
        ])->assertForbidden()->assertJsonPath('message', 'عرض App Secret متاح لمدير النظام فقط');
    }

    public function test_server_meta_credentials_can_be_revealed_without_a_database_account(): void
    {
        $admin = User::factory()->admin()->create();
        config([
            'services.whatsapp.app_id' => '999999999999999',
            'services.whatsapp.app_secret' => 'server-secret-0123456789abcdef',
        ]);

        $this->actingAs($admin)->postJson('/api/admin/integrations/whatsapp-meta/reveal', [
            'currentPassword' => 'password',
        ])->assertOk()
            ->assertJsonPath('appKey', '999999999999999')
            ->assertJsonPath('appSecret', 'server-secret-0123456789abcdef');
    }

    public function test_saved_meta_app_secret_verifies_the_matching_webhook_signature(): void
    {
        $account = $this->account();
        $account->update(['app_secret' => 'fedcba9876543210fedcba9876543210']);
        $payload = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $account->phone_number_id]]]]]]]);
        $signature = 'sha256='.hash_hmac('sha256', $payload, $account->fresh()->app_secret);

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk()
            ->assertJsonPath('processed', 0);
    }

    public function test_inbound_message_is_routed_to_the_matching_whatsapp_number_department(): void
    {
        Queue::fake();
        config(['services.whatsapp.app_secret' => 'secret']);
        $account = WhatsappAccount::query()->create(['name' => 'المبيعات', 'department' => 'sales', 'phone_number' => '+966500000009', 'phone_number_id' => 'sales-100', 'status' => 'active', 'is_default' => false]);
        $payload = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => 'sales-100'], 'contacts' => [['profile' => ['name' => 'عميل جديد']]], 'messages' => [['id' => 'wamid.1', 'from' => '966500000001', 'text' => ['body' => 'أرغب بالخدمة']]]]]]]]]);
        $signature = 'sha256='.hash_hmac('sha256', $payload, 'secret');

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk()->assertJsonPath('processed', 1);
        $this->assertDatabaseHas('conversations', ['whatsapp_account_id' => $account->id, 'department' => 'sales', 'channel' => 'whatsapp']);
        Queue::assertPushed(ProcessAiOperationsMessage::class);
    }

    public function test_delivery_status_webhook_updates_outbox_and_message(): void
    {
        config(['services.whatsapp.app_secret' => 'secret']);
        $account = $this->account();
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->create(['customer_id' => $customer->id, 'channel' => 'whatsapp', 'status' => 'open', 'department' => 'customer_service', 'whatsapp_account_id' => $account->id]);
        OutboxMessage::query()->create(['dedupe_key' => 'status-1', 'conversation_id' => $conversation->id, 'whatsapp_account_id' => $account->id, 'recipient' => $customer->phone, 'kind' => 'text', 'purpose' => 'service', 'body' => 'مرحبًا', 'status' => 'sent', 'provider_message_id' => 'wamid.out.1']);
        Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'sender_type' => 'agent', 'body' => 'مرحبًا', 'provider_message_id' => 'wamid.out.1', 'delivery_status' => 'sent']);
        $payload = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '100001'], 'statuses' => [['id' => 'wamid.out.1', 'status' => 'read']]]]]]]]);
        $signature = 'sha256='.hash_hmac('sha256', $payload, 'secret');

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk()->assertJsonPath('processed', 1);
        $this->assertDatabaseHas('outbox_messages', ['provider_message_id' => 'wamid.out.1', 'status' => 'read']);
        $this->assertDatabaseHas('messages', ['provider_message_id' => 'wamid.out.1', 'delivery_status' => 'read']);
    }

    public function test_admin_can_save_and_test_wasender_credentials_without_disclosure(): void
    {
        Http::fake(['www.wasenderapi.com/api/status' => Http::response(['status' => 'connected'])]);
        $admin = User::factory()->admin()->create();
        $account = $this->account();
        $apiKey = str_repeat('a', 64);
        $webhookSecret = 'wasender-webhook-secret-123';

        $response = $this->actingAs($admin)->patchJson('/api/admin/whatsapp-numbers/'.$account->id, [
            'provider' => 'wasender',
            'wasenderApiKey' => $apiKey,
            'wasenderWebhookSecret' => $webhookSecret,
        ]);

        $response->assertOk()
            ->assertJsonPath('number.provider', 'wasender')
            ->assertJsonPath('number.apiKeyConfigured', true)
            ->assertJsonPath('number.webhookSecretConfigured', true)
            ->assertJsonMissing(['wasenderApiKey' => $apiKey]);
        $this->assertSame($apiKey, $account->fresh()->api_key);
        $this->assertNotSame($apiKey, DB::table('whatsapp_accounts')->where('id', $account->id)->value('api_key'));
        $this->assertStringNotContainsString($apiKey, (string) DB::table('audit_logs')->latest('created_at')->value('metadata'));

        $this->actingAs($admin)->postJson('/api/admin/whatsapp-numbers/'.$account->id.'/test')->assertOk()->assertJsonPath('number.status', 'active');
        Http::assertSent(fn ($request) => $request->url() === 'https://www.wasenderapi.com/api/status' && $request->hasHeader('Authorization', 'Bearer '.$apiKey));
    }

    public function test_transient_wasender_health_failure_does_not_disable_inbound_routing(): void
    {
        Http::fake(['www.wasenderapi.com/api/status' => Http::response([
            'status' => 'disconnected',
        ])]);
        $admin = User::factory()->admin()->create();
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('c', 64),
            'webhook_secret' => 'wasender-transient-failure-secret',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/whatsapp-numbers/'.$account->id.'/test')
            ->assertStatus(502);

        $this->assertDatabaseHas('whatsapp_accounts', [
            'id' => $account->id,
            'status' => 'active',
            'last_test_status' => 'error',
        ]);

        $payload = [
            'event' => 'messages.received',
            'data' => ['messages' => [
                'key' => ['id' => '3EB0AFTERHEALTHFAILURE', 'fromMe' => false, 'cleanedSenderPn' => '966500000006'],
                'messageBody' => 'رسالة بعد تعطل اختبار الاتصال',
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-transient-failure-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);

        $this->assertDatabaseHas('messages', [
            'provider_message_id' => '3EB0AFTERHEALTHFAILURE',
        ]);
    }

    public function test_signed_wasender_webhook_is_accepted_for_error_channel_but_not_disabled_channel(): void
    {
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'webhook_secret' => 'wasender-error-channel-secret',
            'status' => 'error',
        ]);
        $payload = [
            'event' => 'messages.received',
            'data' => ['messages' => [
                'key' => ['id' => '3EB0ERRORCHANNEL', 'fromMe' => false, 'cleanedSenderPn' => '966500000007'],
                'messageBody' => 'رسالة لقناة عليها تحذير',
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-error-channel-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);

        $account->update(['status' => 'disabled']);

        $this->withHeader('X-Webhook-Signature', 'wasender-error-channel-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertUnauthorized();
    }

    public function test_wasender_job_sends_text_with_bearer_api_key(): void
    {
        Http::fake(['www.wasenderapi.com/api/send-message' => Http::response(['success' => true, 'data' => ['msgId' => 100000, 'status' => 'in_progress']])]);
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'api_key' => str_repeat('b', 64)]);
        $outbox = OutboxMessage::query()->create(['dedupe_key' => 'wasender-send-1', 'whatsapp_account_id' => $account->id, 'recipient' => '+966500000001', 'kind' => 'text', 'purpose' => 'service', 'body' => 'رسالة اختبار', 'status' => 'pending']);

        (new SendWhatsAppMessage($outbox->id))->handle();

        $this->assertDatabaseHas('outbox_messages', ['id' => $outbox->id, 'status' => 'sent', 'provider_message_id' => '100000']);
        $this->assertDatabaseHas('whatsapp_accounts', ['id' => $account->id, 'last_send_status' => 'sent']);
        Http::assertSent(fn ($request) => $request->url() === 'https://www.wasenderapi.com/api/send-message'
            && $request['to'] === '966500000001@s.whatsapp.net'
            && $request['text'] === 'رسالة اختبار');
    }

    public function test_wasender_http_success_without_provider_success_is_not_marked_sent(): void
    {
        Http::fake(['www.wasenderapi.com/api/send-message' => Http::response(['success' => false, 'message' => 'Session disconnected'])]);
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'api_key' => str_repeat('b', 64)]);
        $outbox = OutboxMessage::query()->create(['dedupe_key' => 'wasender-rejected-1', 'whatsapp_account_id' => $account->id, 'recipient' => '+966500000001', 'kind' => 'text', 'purpose' => 'service', 'body' => 'رسالة اختبار', 'status' => 'pending']);

        try {
            (new SendWhatsAppMessage($outbox->id))->handle();
            $this->fail('The rejected provider response must throw so the queue retries it.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Session disconnected', $e->getMessage());
        }

        $this->assertDatabaseHas('outbox_messages', ['id' => $outbox->id, 'status' => 'failed']);
        $this->assertDatabaseHas('whatsapp_accounts', ['id' => $account->id, 'last_send_status' => 'failed']);
    }

    public function test_wasender_webhook_verifies_secret_and_ingests_incoming_message(): void
    {
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'webhook_secret' => 'wasender-webhook-secret-123']);
        $payload = [
            'event' => 'messages.received',
            'data' => ['messages' => [
                'key' => ['id' => '3EB0X123', 'fromMe' => false, 'cleanedSenderPn' => '966500000001'],
                'messageBody' => 'أرغب بحجز عمرة بدل',
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-123')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);
        $this->assertDatabaseHas('conversations', ['whatsapp_account_id' => $account->id, 'department' => 'customer_service']);
        $this->assertDatabaseHas('messages', ['provider_message_id' => '3EB0X123', 'body' => 'أرغب بحجز عمرة بدل']);
        $this->assertDatabaseHas('whatsapp_accounts', ['id' => $account->id, 'last_webhook_event' => 'messages.received']);
        $this->assertDatabaseHas('integration_events', ['provider' => 'wasender', 'event_type' => 'messages.received', 'status' => 'processed']);

        $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-123')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk()
            ->assertJsonPath('processed', 0);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('integration_events', 1);

        $this->withHeader('X-Webhook-Signature', 'wrong-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertUnauthorized();
    }

    public function test_wasender_status_updates_cannot_downgrade_a_read_message(): void
    {
        $account = $this->account();
        $account->update(['provider' => 'wasender', 'webhook_secret' => 'wasender-webhook-secret-123']);
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->create(['customer_id' => $customer->id, 'channel' => 'whatsapp', 'status' => 'open', 'department' => 'customer_service', 'whatsapp_account_id' => $account->id]);
        OutboxMessage::query()->create(['dedupe_key' => 'wasender-status-order', 'conversation_id' => $conversation->id, 'whatsapp_account_id' => $account->id, 'recipient' => $customer->phone, 'kind' => 'text', 'purpose' => 'service', 'body' => 'مرحبًا', 'status' => 'read', 'provider_message_id' => '100001']);
        Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'sender_type' => 'agent', 'body' => 'مرحبًا', 'provider_message_id' => '100001', 'delivery_status' => 'read', 'delivered_at' => now(), 'read_at' => now()]);

        $payload = ['event' => 'messages.update', 'timestamp' => 100, 'data' => ['key' => ['id' => '100001'], 'update' => ['status' => 2]]];
        $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-123')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk();

        $this->assertDatabaseHas('outbox_messages', ['provider_message_id' => '100001', 'status' => 'read']);
        $this->assertDatabaseHas('messages', ['provider_message_id' => '100001', 'delivery_status' => 'read']);
    }

    public function test_wasender_webhook_resolves_active_channel_by_signature_without_account_query(): void
    {
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'webhook_secret' => 'wasender-webhook-secret-456',
        ]);
        $payload = [
            'event' => 'messages.received',
            'data' => ['messages' => [
                'key' => ['id' => '3EB0NOQUERY', 'fromMe' => false, 'cleanedSenderPn' => '966500000002'],
                'messageBody' => 'رسالة بدون account في الرابط',
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-456')
            ->postJson('/api/whatsapp/wasender/webhook', $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);

        $this->assertDatabaseHas('conversations', ['whatsapp_account_id' => $account->id, 'status' => 'open']);
        $this->assertDatabaseHas('messages', ['provider_message_id' => '3EB0NOQUERY']);
    }

    public function test_wasender_media_message_creates_visible_conversation(): void
    {
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'webhook_secret' => 'wasender-webhook-secret-media',
        ]);
        $payload = [
            'event' => 'messages.received',
            'data' => ['messages' => [
                'key' => ['id' => '3EB0MEDIA', 'fromMe' => false, 'cleanedSenderPn' => '966500000003'],
                'message' => ['imageMessage' => ['url' => 'https://example.invalid/image']],
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-media')
            ->postJson('/api/whatsapp/wasender/webhook', $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);

        $this->assertDatabaseHas('messages', ['provider_message_id' => '3EB0MEDIA', 'body' => '[صورة]']);
    }

    public function test_failed_wasender_webhook_can_be_recovered_without_provider_resend(): void
    {
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'webhook_secret' => 'wasender-webhook-secret-recovery',
        ]);
        $payload = [
            'event' => 'messages.received',
            'timestamp' => 200,
            'data' => ['messages' => [
                'key' => ['id' => '3EB0RECOVERY', 'fromMe' => false, 'cleanedSenderPn' => '966500000004'],
                'messageBody' => 'رسالة أعيدت معالجتها',
            ]],
        ];
        $event = IntegrationEvent::query()->create([
            'provider' => 'wasender',
            'whatsapp_account_id' => $account->id,
            'external_event_id' => hash('sha256', 'recovery-event'),
            'event_type' => 'messages.received',
            'payload_hash' => hash('sha256', json_encode($payload)),
            'payload' => $payload,
            'status' => 'failed',
            'attempts' => 1,
            'next_attempt_at' => now()->subSecond(),
            'error_message' => 'Temporary database error',
        ]);

        $result = app(WhatsAppService::class)->retryFailedWasender();

        $this->assertSame(['retried' => 1, 'processed' => 1, 'failed' => 0], $result);
        $this->assertDatabaseHas('integration_events', ['id' => $event->id, 'status' => 'processed']);
        $this->assertDatabaseHas('messages', ['provider_message_id' => '3EB0RECOVERY', 'body' => 'رسالة أعيدت معالجتها']);
    }

    public function test_wasender_webhook_is_not_blocked_by_the_public_api_sixty_request_limit(): void
    {
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'webhook_secret' => 'wasender-webhook-secret-burst',
        ]);
        $payload = [
            'event' => 'messages.received',
            'timestamp' => 300,
            'data' => ['messages' => [
                'key' => ['id' => '3EB0BURST', 'fromMe' => false, 'cleanedSenderPn' => '966500000005'],
                'messageBody' => 'اختبار استقبال متكرر',
            ]],
        ];

        for ($attempt = 0; $attempt < 70; $attempt++) {
            $this->withHeader('X-Webhook-Signature', 'wasender-webhook-secret-burst')
                ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
                ->assertOk();
        }

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('integration_events', 1);
    }

    public function test_wasender_inbound_text_is_answered_by_openai_and_sent_to_the_same_customer(): void
    {
        config([
            'services.openai.key' => 'test-openai-key',
            'services.openai.model' => 'gpt-5-mini',
            'services.openai.whatsapp_auto_reply' => true,
        ]);
        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'output' => [[
                    'content' => [[
                        'type' => 'output_text',
                        'text' => 'أهلًا بك، سعر عمرة البدل موضح في الخدمة ويمكنني مساعدتك في إكمال الطلب.',
                    ]],
                ]],
            ]),
            'www.wasenderapi.com/api/send-message' => Http::response([
                'success' => true,
                'data' => ['msgId' => 'BOT-REPLY-1'],
            ]),
        ]);
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('a', 64),
            'webhook_secret' => 'wasender-ai-secret',
        ]);
        $this->enableAssistant($account);
        $payload = [
            'event' => 'messages.received',
            'timestamp' => 500,
            'data' => ['messages' => [
                'key' => ['id' => 'INBOUND-AI-1', 'fromMe' => false, 'cleanedSenderPn' => '201111111111'],
                'messageBody' => 'كم سعر عمرة البدل؟',
            ]],
        ];

        $this->withHeader('X-Webhook-Signature', 'wasender-ai-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, $payload)
            ->assertOk()
            ->assertJsonPath('processed', 1);

        $this->assertDatabaseHas('messages', [
            'provider_message_id' => 'INBOUND-AI-1',
            'direction' => 'inbound',
            'sender_type' => 'customer',
        ]);
        $this->assertDatabaseHas('messages', [
            'provider_message_id' => 'BOT-REPLY-1',
            'direction' => 'outbound',
            'sender_type' => 'assistant',
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'recipient' => '+201111111111',
            'sender_type' => 'assistant',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('conversations', ['mode' => 'bot', 'status' => 'open']);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
            && $request['model'] === 'gpt-5-mini'
            && data_get($request->data(), 'input.0.role') === 'user'
            && data_get($request->data(), 'input.0.content') === 'كم سعر عمرة البدل؟'
            && $request['store'] === false);
        Http::assertSent(fn ($request) => $request->url() === 'https://www.wasenderapi.com/api/send-message'
            && $request['to'] === '+201111111111'
            && str_contains((string) $request['text'], 'سعر عمرة البدل'));
    }

    public function test_wasender_upsert_of_the_same_message_does_not_send_a_second_ai_reply(): void
    {
        config([
            'services.openai.key' => 'test-openai-key',
            'services.openai.whatsapp_auto_reply' => true,
        ]);
        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'output' => [['content' => [['type' => 'output_text', 'text' => 'رد واحد فقط']]]],
            ]),
            'www.wasenderapi.com/api/send-message' => Http::response([
                'success' => true,
                'data' => ['msgId' => 'BOT-DEDUPED-1'],
            ]),
        ]);
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('a', 64),
            'webhook_secret' => 'wasender-ai-dedupe-secret',
        ]);
        $this->enableAssistant($account);
        $message = [
            'key' => ['id' => 'INBOUND-DEDUPED-1', 'fromMe' => false, 'cleanedSenderPn' => '201111111112'],
            'messageBody' => 'مرحبًا',
        ];

        foreach (['messages.received', 'messages.upsert'] as $index => $event) {
            $this->withHeader('X-Webhook-Signature', 'wasender-ai-dedupe-secret')
                ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, [
                    'event' => $event,
                    'timestamp' => 600 + $index,
                    'data' => ['messages' => $message],
                ])->assertOk();
        }

        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(2);
    }

    public function test_human_owned_conversation_never_receives_an_automatic_reply(): void
    {
        config([
            'services.openai.key' => 'test-openai-key',
            'services.openai.whatsapp_auto_reply' => true,
        ]);
        Http::fake();
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('a', 64),
            'webhook_secret' => 'wasender-human-secret',
        ]);
        $this->enableAssistant($account);
        $customer = Customer::query()->create(['name' => 'عميل', 'phone' => '+201111111113']);
        $conversation = Conversation::query()->create([
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'mode' => 'human',
            'department' => 'customer_service',
            'whatsapp_account_id' => $account->id,
        ]);

        $this->withHeader('X-Webhook-Signature', 'wasender-human-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, [
                'event' => 'messages.received',
                'timestamp' => 700,
                'data' => ['messages' => [
                    'key' => ['id' => 'INBOUND-HUMAN-1', 'fromMe' => false, 'cleanedSenderPn' => '201111111113'],
                    'messageBody' => 'أحتاج متابعة الموظف',
                ]],
            ])->assertOk();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id, 'mode' => 'human']);
        $this->assertDatabaseCount('outbox_messages', 0);
        Http::assertNothingSent();
    }

    public function test_restricted_question_is_answered_with_the_fallback_and_handed_to_an_agent(): void
    {
        config([
            'services.openai.key' => 'test-openai-key',
            'services.openai.whatsapp_auto_reply' => true,
        ]);
        Http::fake([
            'www.wasenderapi.com/api/send-message' => Http::response([
                'success' => true,
                'data' => ['msgId' => 'BOT-HANDOFF-1'],
            ]),
        ]);
        AssistantSetting::query()->create([
            'display_name' => 'مساعد المعتمر',
            'tone' => 'friendly_professional',
            'max_words' => 90,
            'max_sentences' => 5,
            'allowed_topics' => ['الحجز'],
            'blocked_topics' => [],
            'handoff_enabled' => true,
            'whatsapp_enabled' => true,
            'groups_enabled' => false,
            'confidence_threshold' => 75,
            'fallback_message' => 'سأحوّلك الآن إلى أحد الزملاء لخدمتك.',
            'status' => 'active',
        ]);
        $account = $this->account();
        $account->update([
            'provider' => 'wasender',
            'api_key' => str_repeat('a', 64),
            'webhook_secret' => 'wasender-handoff-secret',
        ]);
        $account->update(['assistant_enabled' => true]);

        $this->withHeader('X-Webhook-Signature', 'wasender-handoff-secret')
            ->postJson('/api/whatsapp/wasender/webhook?account='.$account->id, [
                'event' => 'messages.received',
                'timestamp' => 800,
                'data' => ['messages' => [
                    'key' => ['id' => 'INBOUND-HANDOFF-1', 'fromMe' => false, 'cleanedSenderPn' => '201111111114'],
                    'messageBody' => 'هل يجوز ذلك شرعًا؟',
                ]],
            ])->assertOk();

        $this->assertDatabaseHas('conversations', ['mode' => 'waiting_agent', 'status' => 'waiting_agent']);
        $this->assertDatabaseHas('messages', [
            'provider_message_id' => 'BOT-HANDOFF-1',
            'sender_type' => 'assistant',
            'body' => 'سأحوّلك الآن إلى أحد الزملاء لخدمتك.',
        ]);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses');
    }
}
