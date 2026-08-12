<?php

namespace App\Services;

use App\Jobs\ProcessAiOperationsMessage;
use App\Models\AiConversationThread;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\IntegrationEvent;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use App\Models\WhatsappTemplate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class WhatsAppService
{
    public const OPT_OUT = ['توقف', 'الغاء', 'إلغاء', 'لا ترسل', 'stop', 'unsubscribe'];

    public function __construct(private readonly NodeMediaService $nodeMedia) {}

    public function validSignature(string $raw, ?string $signature): bool
    {
        $payload = json_decode($raw, true) ?: [];
        $phoneId = data_get($payload, 'entry.0.changes.0.value.metadata.phone_number_id');
        $account = $phoneId ? WhatsappAccount::query()->where('phone_number_id', $phoneId)->first() : null;
        $secret = (string) ($account?->app_secret ?: '');
        if ($secret === '' && $account?->app_secret_secret_ref) {
            $secret = (string) getenv($account->app_secret_secret_ref);
        }
        if ($secret === '') {
            $secret = (string) config('services.whatsapp.app_secret');
        }

        return $secret !== '' && is_string($signature) && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $signature);
    }

    public function verifyToken(?string $accountId = null): string
    {
        $account = $accountId ? WhatsappAccount::query()->find($accountId) : null;

        return $account?->verify_token_secret_ref ? (string) getenv($account->verify_token_secret_ref) : (string) config('services.whatsapp.verify_token');
    }

    public function validWasenderSignature(?WhatsappAccount $account, ?string $signature): bool
    {
        $secret = (string) ($account?->webhook_secret ?: config('services.wasender.webhook_secret'));

        return $account?->provider === 'wasender'
            && $secret !== ''
            && is_string($signature)
            && hash_equals($secret, $signature);
    }

    public function resolveWasenderAccount(?string $accountId, ?string $signature): ?WhatsappAccount
    {
        if (! is_string($signature) || $signature === '') {
            return null;
        }

        $query = WhatsappAccount::query()
            ->where('provider', 'wasender')
            // A transient provider health-check failure must not disable a
            // correctly signed inbound webhook. Only an explicit operator
            // action may stop inbound routing.
            ->where('status', '!=', 'disabled');

        if ($accountId) {
            $account = (clone $query)->find($accountId);

            return $this->validWasenderSignature($account, $signature) ? $account : null;
        }

        $matches = $query->get()->filter(
            fn (WhatsappAccount $account) => $this->validWasenderSignature($account, $signature)
        );

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function isOptOut(string $text): bool
    {
        $normalized = mb_strtolower(trim($text));

        return collect(self::OPT_OUT)->contains(fn ($phrase) => $normalized === mb_strtolower($phrase));
    }

    public function queue(array $data): OutboxMessage
    {
        $account = isset($data['whatsappAccountId'])
            ? WhatsappAccount::query()->whereIn('status', ['active', 'error'])->find($data['whatsappAccountId'])
            : WhatsappAccount::query()->where('status', 'active')->where('is_default', true)->first();
        $recipient = $this->normalizeRecipient((string) $data['to']);
        $customer = str_ends_with($recipient, '@g.us') ? null : Customer::query()->where('company_id', $account?->company_id)->where('phone', $recipient)->first();
        if (($data['purpose'] ?? 'service') === 'marketing') {
            if (! $customer?->marketing_consent || $customer->whatsapp_marketing_opt_out_at) {
                throw ValidationException::withMessages(['to' => 'العميل غير موافق على الرسائل التسويقية']);
            }
            if (blank($data['templateName'] ?? null)) {
                throw ValidationException::withMessages(['templateName' => 'قالب واتساب معتمد مطلوب للتسويق']);
            }
        }

        if (($data['purpose'] ?? 'service') === 'service' && ($customer?->whatsapp_opt_out_at || $customer?->whatsapp_service_opt_out_at)) {
            throw ValidationException::withMessages(['to' => 'العميل أوقف رسائل واتساب الخدمية']);
        }

        $conversation = isset($data['conversationId']) ? Conversation::query()->find($data['conversationId']) : null;
        // Service conversations use the connected WaSenderAPI session. Manual
        // and assistant replies are normal text and are not blocked by Meta's
        // template/customer-care-window policy. Marketing consent stays active.

        if (! $account && blank(config('services.whatsapp.phone_number_id'))) {
            throw ValidationException::withMessages(['whatsappAccountId' => 'لا يوجد رقم واتساب نشط']);
        }

        return OutboxMessage::query()->firstOrCreate(['dedupe_key' => $data['dedupeKey'] ?? hash('sha256', json_encode($data).microtime(true))], [
            'conversation_id' => $conversation?->id, 'booking_id' => $data['bookingId'] ?? null, 'whatsapp_account_id' => $account?->id, 'recipient' => $recipient, 'kind' => filled($data['mediaType'] ?? null) ? 'media' : (blank($data['templateName'] ?? null) ? 'text' : 'template'), 'purpose' => $data['purpose'] ?? 'service', 'sender_type' => in_array($data['senderType'] ?? null, ['assistant', 'agent', 'system'], true) ? $data['senderType'] : 'agent', 'campaign_name' => $data['campaignName'] ?? null, 'body' => $data['body'] ?? null, 'template_name' => $data['templateName'] ?? null, 'template_parameters' => $data['templateParameters'] ?? null, 'media_type' => $data['mediaType'] ?? null, 'media_path' => $data['mediaPath'] ?? null, 'media_mime' => $data['mediaMime'] ?? null, 'media_name' => $data['mediaName'] ?? null, 'status' => 'pending', 'available_at' => now(),
        ]);
    }

    /**
     * Resolve the customer-care window defensively. Older/imported threads may
     * have a missing or stale expiry even though a recent inbound message is
     * already stored. The newest trusted inbound timestamp wins and the
     * denormalized conversation columns self-heal.
     *
     * @return array{isOpen: bool, expiresAt: ?CarbonInterface, lastCustomerMessageAt: ?CarbonInterface}
     */
    public function replyWindow(Conversation $conversation): array
    {
        $lastCustomerMessageAt = $conversation->last_customer_message_at;
        $latestInbound = $conversation->messages()
            ->where('direction', 'inbound')
            ->latest('created_at')
            ->value('created_at');

        if ($latestInbound) {
            $latestInbound = $latestInbound instanceof CarbonInterface
                ? $latestInbound
                : Carbon::parse($latestInbound);
            if (! $lastCustomerMessageAt || $latestInbound->gt($lastCustomerMessageAt)) {
                $lastCustomerMessageAt = $latestInbound;
            }
        }

        $derivedExpiry = $lastCustomerMessageAt?->copy()->addHours(24);
        $storedExpiry = $conversation->whatsapp_window_expires_at;
        $expiresAt = match (true) {
            $derivedExpiry && $storedExpiry => $derivedExpiry->gt($storedExpiry) ? $derivedExpiry : $storedExpiry,
            (bool) $derivedExpiry => $derivedExpiry,
            default => $storedExpiry,
        };

        if ($lastCustomerMessageAt && (
            ! $conversation->last_customer_message_at
            || ! $conversation->last_customer_message_at->equalTo($lastCustomerMessageAt)
            || ! $conversation->whatsapp_window_expires_at
            || ! $conversation->whatsapp_window_expires_at->equalTo($expiresAt)
        )) {
            $conversation->update([
                'last_customer_message_at' => $lastCustomerMessageAt,
                'whatsapp_window_expires_at' => $expiresAt,
            ]);
        }

        return [
            'isOpen' => $expiresAt?->isFuture() ?? false,
            'expiresAt' => $expiresAt,
            'lastCustomerMessageAt' => $lastCustomerMessageAt,
        ];
    }

    /** @return array{synced: int, approved: int} */
    public function syncMetaTemplates(WhatsappAccount $account): array
    {
        if ($account->provider !== 'meta' || blank($account->business_account_id)) {
            throw ValidationException::withMessages(['whatsappAccountId' => 'القناة لا تحتوي معرف حساب أعمال Meta']);
        }
        $token = $account->access_token_secret_ref
            ? (string) getenv($account->access_token_secret_ref)
            : (string) config('services.whatsapp.access_token');
        if ($token === '') {
            throw ValidationException::withMessages(['whatsappAccountId' => 'رمز وصول Meta غير مهيأ لهذه القناة']);
        }

        $version = $account->graph_version ?: config('services.whatsapp.graph_version');
        $url = "https://graph.facebook.com/{$version}/{$account->business_account_id}/message_templates";
        $query = ['fields' => 'name,status,language,category,components,rejected_reason', 'limit' => 250];
        $synced = 0;
        $approved = 0;

        for ($page = 0; $page < 10 && $url; $page++) {
            $response = Http::timeout(30)->withToken($token)->get($url, $query)->throw()->json();
            foreach ($response['data'] ?? [] as $remote) {
                $name = (string) ($remote['name'] ?? '');
                $language = (string) ($remote['language'] ?? '');
                if ($name === '' || $language === '') {
                    continue;
                }
                $body = collect($remote['components'] ?? [])->firstWhere('type', 'BODY')['text'] ?? $name;
                preg_match_all('/\{\{(\d+)\}\}/', (string) $body, $matches);
                $count = count(array_unique($matches[1] ?? []));
                $status = match (strtoupper((string) ($remote['status'] ?? ''))) {
                    'APPROVED' => 'approved',
                    'PENDING', 'IN_APPEAL', 'PENDING_DELETION' => 'pending',
                    'REJECTED' => 'rejected',
                    default => 'disabled',
                };
                $existing = WhatsappTemplate::query()->withoutGlobalScopes()->where([
                    'company_id' => $account->company_id,
                    'meta_name' => $name,
                    'language' => $language,
                ])->first();
                $variables = $existing?->variables;
                if (! is_array($variables) || count($variables) !== $count) {
                    $variables = collect(range(1, $count))->map(fn ($i) => 'المتغير '.$i)->all();
                    if ($count === 0) {
                        $variables = [];
                    }
                }
                WhatsappTemplate::query()->withoutGlobalScopes()->updateOrCreate(
                    ['company_id' => $account->company_id, 'meta_name' => $name, 'language' => $language],
                    ['whatsapp_account_id' => $account->id, 'display_name' => $existing?->display_name ?: $name, 'category' => strtolower((string) ($remote['category'] ?? 'utility')), 'status' => $status, 'body' => $body, 'variables' => $variables, 'rejection_reason' => $remote['rejected_reason'] ?? null]
                );
                $synced++;
                if ($status === 'approved') {
                    $approved++;
                }
            }
            $url = data_get($response, 'paging.next');
            $query = [];
        }

        return ['synced' => $synced, 'approved' => $approved];
    }

    public function ingest(array $payload): int
    {
        $count = 0;
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $phoneId = data_get($change, 'value.metadata.phone_number_id');
                $account = $phoneId ? WhatsappAccount::query()->where('phone_number_id', $phoneId)->where('status', 'active')->first() : null;
                foreach ($change['value']['statuses'] ?? [] as $statusUpdate) {
                    $providerId = $statusUpdate['id'] ?? null;
                    $status = $statusUpdate['status'] ?? null;
                    if (! $providerId || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
                        continue;
                    }
                    $error = data_get($statusUpdate, 'errors.0.title') ?: data_get($statusUpdate, 'errors.0.message');
                    $outbox = OutboxMessage::query()->where('provider_message_id', $providerId)->first();
                    if ($outbox) {
                        $outbox->update(['status' => $status, 'last_error' => $error]);
                        if ($outbox->booking_id && $status === 'failed') {
                            $outbox->booking()->update(['certificate_notification_status' => 'failed', 'certificate_notification_error' => $error ?: 'فشل تسليم رسالة الشهادة']);
                        }
                    }
                    Message::query()->where('provider_message_id', $providerId)->update(['delivery_status' => $status, 'delivered_at' => in_array($status, ['delivered', 'read'], true) ? now() : null, 'read_at' => $status === 'read' ? now() : null, 'error_code' => data_get($statusUpdate, 'errors.0.code')]);
                    $count++;
                }
                foreach ($change['value']['messages'] ?? [] as $incoming) {
                    $from = $this->normalizePhone($incoming['from'] ?? '');
                    $body = $incoming['text']['body'] ?? '';
                    $customer = Customer::query()->firstOrCreate(['company_id' => $account?->company_id, 'phone' => $from], ['name' => $change['value']['contacts'][0]['profile']['name'] ?? $from]);
                    if ($this->isOptOut($body)) {
                        $customer->update(['whatsapp_opt_out_at' => now(), 'whatsapp_marketing_opt_out_at' => now()]);
                    }
                    $identity = ['company_id' => $account?->company_id, 'customer_id' => $customer->id, 'channel' => 'whatsapp', 'status' => 'open'];
                    if ($account) {
                        $identity['whatsapp_account_id'] = $account->id;
                    }
                    $conversation = Conversation::query()->firstOrCreate($identity, ['mode' => 'bot', 'department' => $account?->department ?: 'customer_service']);
                    $conversation->update(['last_customer_message_at' => now(), 'last_message_at' => now(), 'whatsapp_window_expires_at' => now()->addHours(24), 'opt_out_at' => $this->isOptOut($body) ? now() : $conversation->opt_out_at, 'unread_count' => $conversation->unread_count + 1, 'first_response_due_at' => $conversation->first_response_at ? $conversation->first_response_due_at : ($conversation->first_response_due_at ?: now()->addMinutes(5))]);
                    $customer->update(['last_contact_at' => now()]);
                    $stored = Message::query()->firstOrCreate(
                        ['provider_message_id' => $incoming['id'] ?? Str::uuid()->toString()],
                        ['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => $body, 'delivery_status' => 'received', 'sender_phone' => $from]
                    );
                    if ($stored->wasRecentlyCreated && ! $this->isOptOut($body) && $account) {
                        ProcessAiOperationsMessage::dispatch($stored->id);
                    }
                    $count++;
                }
            }
        }

        return $count;
    }

    public function ingestWasender(array $payload, WhatsappAccount $account): int
    {
        $event = (string) ($payload['event'] ?? '');
        $account->update(['last_webhook_at' => now(), 'last_webhook_event' => mb_substr($event ?: 'unknown', 0, 80)]);
        $externalEventId = $this->wasenderEventId($payload);
        $integrationEvent = IntegrationEvent::query()->firstOrCreate(
            ['provider' => 'wasender', 'external_event_id' => $externalEventId],
            [
                'whatsapp_account_id' => $account->id,
                'event_type' => $event ?: 'unknown',
                'payload_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''),
                'payload' => $payload,
                'status' => 'received',
            ]
        );
        if (! $integrationEvent->whatsapp_account_id) {
            $integrationEvent->update(['whatsapp_account_id' => $account->id]);
        }
        if (! $integrationEvent->wasRecentlyCreated && $integrationEvent->status === 'processed') {
            return 0;
        }

        try {
            $processed = $this->processWasender($payload, $account, $event);
            $integrationEvent->update([
                'status' => 'processed',
                'processed_at' => now(),
                'next_attempt_at' => null,
                'error_message' => null,
            ]);

            return $processed;
        } catch (Throwable $e) {
            $attempts = $integrationEvent->attempts + 1;
            $integrationEvent->update([
                'status' => 'failed',
                'attempts' => $attempts,
                'next_attempt_at' => now()->addMinutes(min(30, 2 ** min($attempts - 1, 4))),
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);
            report($e);

            return 0;
        }
    }

    public function retryFailedWasender(int $limit = 100): array
    {
        $events = IntegrationEvent::query()
            ->where('provider', 'wasender')
            ->where('status', 'failed')
            ->whereNotNull('whatsapp_account_id')
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->oldest()
            ->limit(max(1, min($limit, 500)))
            ->get();

        $result = ['retried' => 0, 'processed' => 0, 'failed' => 0];
        foreach ($events as $integrationEvent) {
            $result['retried']++;
            $account = WhatsappAccount::query()
                ->whereKey($integrationEvent->whatsapp_account_id)
                ->where('provider', 'wasender')
                ->where('status', '!=', 'disabled')
                ->first();
            if (! $account) {
                $integrationEvent->update([
                    'next_attempt_at' => now()->addMinutes(30),
                    'error_message' => 'قناة WasenderAPI غير موجودة أو غير نشطة',
                ]);
                $result['failed']++;

                continue;
            }

            try {
                $this->processWasender(
                    (array) $integrationEvent->payload,
                    $account,
                    (string) $integrationEvent->event_type
                );
                $integrationEvent->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'next_attempt_at' => null,
                    'error_message' => null,
                ]);
                $result['processed']++;
            } catch (Throwable $e) {
                $attempts = $integrationEvent->attempts + 1;
                $integrationEvent->update([
                    'attempts' => $attempts,
                    'next_attempt_at' => now()->addMinutes(min(30, 2 ** min($attempts - 1, 4))),
                    'error_message' => mb_substr($e->getMessage(), 0, 1000),
                ]);
                report($e);
                $result['failed']++;
            }
        }

        return $result;
    }

    private function processWasender(array $payload, WhatsappAccount $account, string $event): int
    {
        if ($event === 'session.status') {
            $status = strtolower((string) (
                data_get($payload, 'data.status')
                ?: data_get($payload, 'data.session.status')
                ?: 'unknown'
            ));
            $connected = $status === 'connected';
            $account->update([
                'last_test_status' => $connected ? 'success' : 'error',
                'last_test_error' => $connected ? null : 'Wasender session status: '.$status,
                'last_test_at' => now(),
            ]);

            return 1;
        }

        if (in_array($event, ['messages.received', 'messages.upsert', 'messages-personal.received', 'messages-group.received'], true)) {
            $incoming = data_get($payload, 'data.messages', []);
            $messages = array_is_list($incoming) ? $incoming : [$incoming];
            $count = 0;
            foreach ($messages as $message) {
                if (! is_array($message) || data_get($message, 'key.fromMe') === true) {
                    continue;
                }
                $isGroup = $event === 'messages-group.received' || str_ends_with((string) data_get($message, 'key.remoteJid', ''), '@g.us');
                $groupJid = $isGroup ? (string) data_get($message, 'key.remoteJid', '') : '';
                $from = $this->normalizePhone((string) (
                    ($isGroup ? data_get($message, 'key.cleanedParticipantPn') : null)
                    ?: ($isGroup ? data_get($message, 'key.participantPn') : null)
                    ?: data_get($message, 'key.cleanedSenderPn')
                    ?: data_get($message, 'key.senderPn')
                    ?: data_get($message, 'key.remoteJid')
                    ?: ''
                ));
                $body = $this->wasenderMessageBody($message);
                if (($from === '+' && ! $isGroup) || ($isGroup && ! str_ends_with($groupJid, '@g.us')) || $body === '') {
                    continue;
                }
                $customer = $from === '+' ? null : Customer::query()->firstOrCreate(['company_id' => $account->company_id, 'phone' => $from], ['name' => $from]);
                if (! $isGroup && $customer && $this->isOptOut($body)) {
                    $customer->update(['whatsapp_opt_out_at' => now(), 'whatsapp_marketing_opt_out_at' => now()]);
                }
                $group = $isGroup ? WhatsappGroup::query()->firstOrCreate(
                    ['whatsapp_account_id' => $account->id, 'group_jid' => $groupJid],
                    ['company_id' => $account->company_id, 'name' => 'مجموعة واتساب '.substr($groupJid, 0, 12), 'assistant_enabled' => false, 'status' => 'active']
                ) : null;
                $group?->update(['last_message_at' => now()]);
                $conversation = Conversation::query()
                    ->where('channel', 'whatsapp')
                    ->where('whatsapp_account_id', $account->id)
                    ->when($isGroup, fn ($query) => $query->where('whatsapp_group_id', $group?->id), fn ($query) => $query->where('customer_id', $customer?->id)->whereNull('whatsapp_group_id'))
                    ->whereNotIn('status', ['resolved', 'closed'])
                    ->latest('last_message_at')
                    ->first();
                if (! $conversation) {
                    $conversation = Conversation::query()->create([
                        'company_id' => $account->company_id,
                        'customer_id' => $isGroup ? null : $customer?->id,
                        'channel' => 'whatsapp',
                        'status' => 'open',
                        'whatsapp_account_id' => $account->id,
                        'whatsapp_group_id' => $group?->id,
                        'conversation_type' => $isGroup ? 'group' : 'personal',
                        'mode' => 'bot',
                        'department' => $account->department,
                    ]);
                }
                $conversation->update(['last_customer_message_at' => now(), 'last_message_at' => now(), 'whatsapp_window_expires_at' => now()->addHours(24), 'opt_out_at' => $this->isOptOut($body) ? now() : $conversation->opt_out_at]);
                $media = $this->persistWasenderMedia($message, $account);
                $stored = Message::query()->firstOrCreate(
                    ['provider_message_id' => (string) (data_get($message, 'key.id') ?: Str::uuid())],
                    ['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => $body, 'delivery_status' => 'received', 'sender_phone' => $from === '+' ? null : $from, 'media_type' => $media['type'] ?? null, 'media_path' => $media['path'] ?? null, 'media_mime' => $media['mime'] ?? null, 'media_name' => $media['name'] ?? null, 'media_size' => $media['size'] ?? null]
                );
                if (! $stored->wasRecentlyCreated) {
                    continue;
                }
                if (! $this->isOptOut($body)) {
                    ProcessAiOperationsMessage::dispatch($stored->id);
                }
                $count++;
            }

            return $count;
        }

        if ($event === 'messages.update') {
            $providerId = (string) data_get($payload, 'data.key.id', '');
            $providerStatus = (int) data_get($payload, 'data.update.status', -1);
            $status = [0 => 'failed', 1 => 'pending', 2 => 'sent', 3 => 'delivered', 4 => 'read', 5 => 'read'][$providerStatus] ?? null;
            if ($providerId === '' || $status === null) {
                return 0;
            }
            $outbox = OutboxMessage::query()
                ->where('provider_message_id', $providerId)
                ->where('whatsapp_account_id', $account->id)
                ->first();
            if ($outbox && $this->canAdvanceStatus($outbox->status, $status)) {
                $outbox->update(['status' => $status]);
            }
            $message = Message::query()->where('provider_message_id', $providerId)->first();
            if ($message && $this->canAdvanceStatus($message->delivery_status, $status)) {
                $message->update([
                    'delivery_status' => $status,
                    'delivered_at' => in_array($status, ['delivered', 'read'], true) ? ($message->delivered_at ?: now()) : $message->delivered_at,
                    'read_at' => $status === 'read' ? ($message->read_at ?: now()) : $message->read_at,
                ]);
            }

            return $outbox || $message ? 1 : 0;
        }

        return 0;
    }

    private function activeAiThread(string $companyId, string $phone): ?AiConversationThread
    {
        return AiConversationThread::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('sender_phone', $phone)
            ->where('status', 'open')
            ->where('last_message_at', '>=', now()->subDays(7))
            ->where(fn ($query) => $query->whereNotNull('open_ticket_id')->orWhereNotNull('open_task_id'))
            ->latest('last_message_at')
            ->first();
    }

    private function wasenderMessageBody(array $message): string
    {
        $body = trim((string) (
            $message['messageBody']
            ?? data_get($message, 'message.conversation')
            ?? data_get($message, 'message.extendedTextMessage.text')
            ?? data_get($message, 'message.imageMessage.caption')
            ?? data_get($message, 'message.videoMessage.caption')
            ?? data_get($message, 'message.documentMessage.caption')
            ?? ''
        ));
        if ($body !== '') {
            return $body;
        }

        $raw = (array) ($message['message'] ?? []);
        $labels = [
            'imageMessage' => '[صورة]',
            'audioMessage' => '[رسالة صوتية]',
            'videoMessage' => '[فيديو]',
            'documentMessage' => '[ملف]',
            'stickerMessage' => '[ملصق]',
            'locationMessage' => '[موقع]',
            'contactMessage' => '[جهة اتصال]',
            'contactsArrayMessage' => '[جهات اتصال]',
        ];
        foreach ($labels as $key => $label) {
            if (array_key_exists($key, $raw)) {
                return $label;
            }
        }

        return $raw === [] ? '' : '[رسالة واتساب]';
    }

    /** @return array{type:string,path:string,mime:string,name:string,size:int}|array{} */
    private function persistWasenderMedia(array $message, WhatsappAccount $account): array
    {
        try {
            $fromNode = $this->nodeMedia->persistWasender($message, $account);
            if ($fromNode !== null) {
                return $fromNode;
            }
        } catch (Throwable $e) {
            // Continue with the local compatibility path so a temporary Node
            // restart never causes the incoming WhatsApp message to disappear.
            report($e);
        }

        $location = $this->wasenderLocation($message);
        if ($location !== null) {
            return $location;
        }
        $mediaMap = ['imageMessage' => 'image', 'videoMessage' => 'video', 'audioMessage' => 'audio', 'documentMessage' => 'document', 'stickerMessage' => 'sticker'];
        $raw = (array) data_get($message, 'message', []);
        $key = collect(array_keys($mediaMap))->first(fn ($candidate) => isset($raw[$candidate]) && is_array($raw[$candidate]));
        if (! $key) {
            return [];
        }

        if (blank($raw[$key]['url'] ?? null) || blank($raw[$key]['mediaKey'] ?? null)) {
            return [];
        }

        $token = (string) ($account->api_key ?: config('services.wasender.api_key'));
        if ($token === '') {
            throw new \RuntimeException('WasenderAPI key is missing while decrypting media');
        }
        $decryptPayload = ['data' => ['messages' => ['key' => ['id' => (string) data_get($message, 'key.id', '')], 'message' => [$key => $raw[$key]]]]];
        $response = Http::timeout(35)->retry(2, 300)->withToken($token)
            ->post(rtrim((string) config('services.wasender.base_url'), '/').'/api/decrypt-media', $decryptPayload)
            ->throw()->json();
        $publicUrl = (string) ($response['publicUrl'] ?? data_get($response, 'data.publicUrl', ''));
        $host = strtolower((string) parse_url($publicUrl, PHP_URL_HOST));
        if ($publicUrl === '' || parse_url($publicUrl, PHP_URL_SCHEME) !== 'https' || ! ($host === 'wasenderapi.com' || str_ends_with($host, '.wasenderapi.com'))) {
            throw new \RuntimeException('WasenderAPI returned an invalid media URL');
        }
        $download = Http::timeout(45)->retry(2, 300)->get($publicUrl)->throw();
        $bytes = $download->body();
        if ($bytes === '' || strlen($bytes) > 25 * 1024 * 1024) {
            throw new \RuntimeException('Incoming WhatsApp media is empty or exceeds 25 MB');
        }
        $mime = mb_substr((string) ($raw[$key]['mimetype'] ?? $download->header('Content-Type') ?: 'application/octet-stream'), 0, 120);
        $extension = $this->safeMediaExtension($mime, $mediaMap[$key]);
        $name = mb_substr((string) ($raw[$key]['fileName'] ?? (($mediaMap[$key]).'-'.data_get($message, 'key.id', Str::uuid()).'.'.$extension)), 0, 255);
        $path = 'whatsapp-media/'.$account->company_id.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extension;
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Unable to persist incoming WhatsApp media');
        }

        return ['type' => $mediaMap[$key], 'path' => $path, 'mime' => $mime, 'name' => $name, 'size' => strlen($bytes)];
    }

    /** @return array{type:string,path:string,mime:string,name:string,size:int}|null */
    private function wasenderLocation(array $message): ?array
    {
        $raw = (array) data_get($message, 'message', []);
        $location = $raw['locationMessage'] ?? $raw['liveLocationMessage'] ?? null;
        if (! is_array($location)) {
            return null;
        }
        $latitude = filter_var($location['degreesLatitude'] ?? $location['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($location['degreesLongitude'] ?? $location['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            return null;
        }

        return [
            'type' => 'location',
            'path' => 'geo:'.(float) $latitude.','.(float) $longitude,
            'mime' => 'application/geo+json',
            'name' => mb_substr((string) ($location['name'] ?? $location['address'] ?? 'موقع واتساب'), 0, 255),
            'size' => 0,
        ];
    }

    private function safeMediaExtension(string $mime, string $type): string
    {
        return [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'audio/ogg' => 'ogg', 'audio/opus' => 'opus', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a',
            'video/mp4' => 'mp4', 'application/pdf' => 'pdf',
        ][$mime] ?? match ($type) {
            'image' => 'jpg', 'sticker' => 'webp', 'audio' => 'ogg', 'video' => 'mp4', default => 'bin'
        };
    }

    private function canAdvanceStatus(?string $current, string $next): bool
    {
        $rank = ['failed' => 0, 'pending' => 1, 'queued' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];
        if ($next === 'failed') {
            return ! in_array($current, ['delivered', 'read'], true);
        }

        return ($rank[$next] ?? -1) >= ($rank[$current ?? 'pending'] ?? -1);
    }

    private function wasenderEventId(array $payload): string
    {
        $event = (string) ($payload['event'] ?? 'unknown');
        $messageId = (string) (
            data_get($payload, 'data.key.id')
            ?: data_get($payload, 'data.messages.key.id')
            ?: data_get($payload, 'data.messages.0.key.id')
            ?: ''
        );
        $timestamp = (string) ($payload['timestamp'] ?? '');

        return hash('sha256', $event.'|'.$messageId.'|'.$timestamp.'|'.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (str_starts_with($digits, '05')) {
            $digits = '966'.substr($digits, 1);
        }
        if (str_starts_with($digits, '5') && strlen($digits) === 9) {
            $digits = '966'.$digits;
        }

        return '+'.$digits;
    }

    private function normalizeRecipient(string $recipient): string
    {
        $recipient = trim($recipient);
        if (preg_match('/^[0-9-]+@g\.us$/', $recipient)) {
            return $recipient;
        }

        return $this->normalizePhone($recipient);
    }
}
