<?php

namespace App\Jobs;

use App\Models\AssistantSetting;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\WhatsappAccount;
use App\Services\ReplyLimitService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 25;

    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public string $outboxId) {}

    public function middleware(): array
    {
        return [(new RateLimited('wasender-send'))->releaseAfter(5)];
    }

    public function handle(ReplyLimitService $replyLimit): void
    {
        $outbox = OutboxMessage::query()->findOrFail($this->outboxId);
        if (in_array($outbox->status, ['sent', 'delivered', 'read'], true)) {
            return;
        }
        $account = $outbox->whatsapp_account_id ? WhatsappAccount::query()->find($outbox->whatsapp_account_id) : null;
        if (($account?->provider ?: 'meta') === 'wasender') {
            $this->sendWithWasender($outbox, $account, $replyLimit);

            return;
        }
        $phoneId = $account?->phone_number_id ?: config('services.whatsapp.phone_number_id');
        $token = $account?->access_token_secret_ref ? getenv($account->access_token_secret_ref) : config('services.whatsapp.access_token');
        if (! $phoneId || ! $token) {
            $error = 'WhatsApp credentials are not configured';
            $outbox->update(['status' => 'failed', 'attempts' => $outbox->attempts + 1, 'last_error' => $error]);
            $account?->update(['last_send_at' => now(), 'last_send_status' => 'failed']);
            $this->updateCertificate($outbox, 'failed', $error);

            return;
        }
        $text = $outbox->kind === 'text'
            ? $this->finalAssistantText($outbox, (string) $outbox->body, '', $replyLimit)
            : (string) $outbox->body;
        $payload = ['messaging_product' => 'whatsapp', 'to' => ltrim($outbox->recipient, '+'), 'type' => $outbox->kind];
        if ($outbox->kind === 'template') {
            $payload['template'] = ['name' => $outbox->template_name, 'language' => ['code' => $account?->template_language ?: 'ar'], 'components' => [['type' => 'body', 'parameters' => collect($outbox->template_parameters ?? [])->map(fn ($v) => ['type' => 'text', 'text' => (string) $v])->all()]]];
        } else {
            $payload['text'] = ['preview_url' => false, 'body' => $text];
        }
        try {
            $response = Http::timeout(20)->withToken($token)->post('https://graph.facebook.com/'.($account?->graph_version ?: config('services.whatsapp.graph_version')).'/'.$phoneId.'/messages', $payload)->throw()->json();
            $messageId = $response['messages'][0]['id'] ?? null;
            if (! is_string($messageId) || $messageId === '') {
                throw new \RuntimeException('Meta accepted the request without returning a message id');
            }
            $outbox->update(['status' => 'sent', 'attempts' => $outbox->attempts + 1, 'provider_message_id' => $messageId, 'last_error' => null]);
            $account?->update(['last_send_at' => now(), 'last_send_status' => 'sent']);
            $this->updateCertificate($outbox, 'sent');
            if ($outbox->conversation_id) {
                Message::query()->create(['conversation_id' => $outbox->conversation_id, 'direction' => 'outbound', 'sender_type' => $outbox->sender_type ?: 'agent', 'body' => $text ?: 'Template: '.$outbox->template_name, 'provider_message_id' => $messageId, 'delivery_status' => 'sent']);
            }
        } catch (\Throwable $e) {
            $outbox->update(['status' => 'failed', 'attempts' => $outbox->attempts + 1, 'last_error' => mb_substr($e->getMessage(), 0, 1000)]);
            $account?->update(['last_send_at' => now(), 'last_send_status' => 'failed']);
            $this->updateCertificate($outbox, 'failed', $e->getMessage());
            throw $e;
        }
    }

    private function sendWithWasender(OutboxMessage $outbox, WhatsappAccount $account, ReplyLimitService $replyLimit): void
    {
        $token = $account->api_key ?: config('services.wasender.api_key');
        if (! $token) {
            $error = 'WasenderAPI key is not configured';
            $outbox->update(['status' => 'failed', 'attempts' => $outbox->attempts + 1, 'last_error' => $error]);
            $account->update(['last_send_at' => now(), 'last_send_status' => 'failed']);
            $this->updateCertificate($outbox, 'failed', $error);

            return;
        }

        $text = $this->wasenderText($outbox, $replyLimit);
        try {
            $payload = ['to' => $this->wasenderJid((string) $outbox->recipient)];
            if ($text !== '') {
                $payload['text'] = $text;
            }
            if (filled($outbox->media_type) && filled($outbox->media_path)) {
                $payload[$this->wasenderMediaField((string) $outbox->media_type)] = $this->uploadMediaToWasender($outbox, (string) $token);
            }
            $response = Http::timeout(20)
                ->withToken($token)
                ->post(rtrim(config('services.wasender.base_url'), '/').'/api/send-message', $payload)->throw()->json();
            $messageId = data_get($response, 'data.msgId');
            if (($response['success'] ?? false) !== true || (! is_int($messageId) && ! is_string($messageId)) || (string) $messageId === '') {
                $providerMessage = data_get($response, 'message') ?: data_get($response, 'error') ?: 'WasenderAPI rejected the message';
                throw new \RuntimeException(mb_substr((string) $providerMessage, 0, 500));
            }
            $outbox->update(['status' => 'sent', 'attempts' => $outbox->attempts + 1, 'provider_message_id' => $messageId ? (string) $messageId : null, 'last_error' => null]);
            $account->update(['last_send_at' => now(), 'last_send_status' => 'sent']);
            $this->updateCertificate($outbox, 'sent');
            if ($outbox->conversation_id) {
                Message::query()->create(['conversation_id' => $outbox->conversation_id, 'direction' => 'outbound', 'sender_type' => $outbox->sender_type ?: 'agent', 'body' => $text ?: '['.$outbox->media_type.']', 'provider_message_id' => $messageId ? (string) $messageId : null, 'delivery_status' => 'sent', 'media_type' => $outbox->media_type, 'media_path' => $outbox->media_path, 'media_mime' => $outbox->media_mime, 'media_name' => $outbox->media_name, 'media_size' => filled($outbox->media_path) && Storage::disk('local')->exists($outbox->media_path) ? Storage::disk('local')->size($outbox->media_path) : null]);
            }
        } catch (\Throwable $e) {
            $outbox->update(['status' => 'failed', 'attempts' => $outbox->attempts + 1, 'last_error' => mb_substr($e->getMessage(), 0, 1000)]);
            $account->update(['last_send_at' => now(), 'last_send_status' => 'failed']);
            $this->updateCertificate($outbox, 'failed', $e->getMessage());
            throw $e;
        }
    }

    private function uploadMediaToWasender(OutboxMessage $outbox, string $token): string
    {
        if (! Storage::disk('local')->exists((string) $outbox->media_path)) {
            throw new \RuntimeException('Outgoing WhatsApp media file is missing');
        }
        $bytes = Storage::disk('local')->get((string) $outbox->media_path);
        $response = Http::timeout(60)->retry(2, 300)->withToken($token)
            ->withBody($bytes, (string) ($outbox->media_mime ?: 'application/octet-stream'))
            ->post(rtrim((string) config('services.wasender.base_url'), '/').'/api/upload')
            ->throw()->json();
        $url = (string) ($response['publicUrl'] ?? data_get($response, 'data.publicUrl', ''));
        if ($url === '') {
            throw new \RuntimeException('WasenderAPI media upload did not return a public URL');
        }

        return $url;
    }

    private function wasenderMediaField(string $type): string
    {
        return match ($type) {
            'image' => 'imageUrl', 'video' => 'videoUrl', 'audio' => 'audioUrl',
            'sticker' => 'stickerUrl', default => 'documentUrl',
        };
    }

    private function wasenderJid(string $recipient): string
    {
        $recipient = trim($recipient);
        if (preg_match('/^[0-9-]+@(g\.us|s\.whatsapp\.net|newsletter)$/', $recipient)) {
            return $recipient;
        }
        $digits = preg_replace('/\D+/', '', $recipient) ?: '';
        throw_if($digits === '', new \RuntimeException('رقم مستلم واتساب غير صالح'));

        return $digits.'@s.whatsapp.net';
    }

    private function outboxCompanyName(OutboxMessage $outbox): string
    {
        $companyName = 'شركتنا';
        if ($outbox->whatsapp_account_id) {
            $companyId = WhatsappAccount::query()->find($outbox->whatsapp_account_id)?->company_id;
            $companyName = $companyId ? (Company::query()->find($companyId)?->name ?: $companyName) : $companyName;
        }

        return $companyName;
    }

    private function wasenderText(OutboxMessage $outbox, ReplyLimitService $replyLimit): string
    {
        $companyName = $this->outboxCompanyName($outbox);
        $employeeName = trim((string) ($outbox->sent_by_name ?? ''));
        $signatureParts = array_filter([$companyName, $employeeName !== '' ? $employeeName : null]);
        $signature = "\n\n— ".implode(' | ', $signatureParts);
        if (filled($outbox->body)) {
            $body = (string) $outbox->body;
            $suffix = str_contains($body, $companyName) ? '' : trim($signature);

            return $this->finalAssistantText($outbox, $body, $suffix, $replyLimit);
        }
        $parameters = array_values($outbox->template_parameters ?? []);
        if ($outbox->booking_id && count($parameters) >= 2) {
            return "تم بحمد الله إتمام عمرة البدل عن {$parameters[0]}.\nشهادة الإتمام: {$parameters[1]}".$signature;
        }

        return trim('مرحبًا '.($parameters[0] ?? '')."\nرسالة من شركة {$companyName}.");
    }

    private function finalAssistantText(OutboxMessage $outbox, string $body, string $suffix, ReplyLimitService $replyLimit): string
    {
        if ($outbox->sender_type !== 'assistant') {
            return trim($body.($suffix !== '' ? "\n\n".$suffix : ''));
        }
        $companyId = $outbox->whatsappAccount?->company_id ?: $outbox->conversation?->company_id;
        $settings = $companyId ? AssistantSetting::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('status', 'active')->latest()->first() : null;

        return $replyLimit->limitWithSuffix(
            $body,
            $suffix,
            $settings?->max_words ?: 90,
            $settings?->max_sentences ?: 5,
        );
    }

    private function updateCertificate(OutboxMessage $outbox, string $status, ?string $error = null): void
    {
        if (! $outbox->booking_id) {
            return;
        }
        $booking = Booking::query()->find($outbox->booking_id);
        if (! $booking) {
            return;
        }
        $booking->update([
            'certificate_notification_status' => $status,
            'certificate_notification_attempts' => $booking->certificate_notification_attempts + 1,
            'certificate_notification_error' => $error ? mb_substr($error, 0, 1000) : null,
            'certificate_notified_at' => $status === 'sent' ? now() : $booking->certificate_notified_at,
        ]);
    }
}
