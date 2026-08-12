<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendWhatsAppMessage;
use App\Services\AuditService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Throwable;

class WhatsAppController extends Controller
{
    public function verify(Request $request, WhatsAppService $service)
    {
        $mode = $request->query('hub.mode', $request->query('hub_mode'));
        $token = $request->query('hub.verify_token', $request->query('hub_verify_token'));
        $challenge = $request->query('hub.challenge', $request->query('hub_challenge'));
        $expected = $service->verifyToken($request->query('account'));
        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }
        abort(403, 'رمز التحقق غير صالح');
    }

    public function webhook(Request $request, WhatsAppService $service)
    {
        abort_unless($service->validSignature($request->getContent(), $request->header('X-Hub-Signature-256')), 401, 'توقيع Meta غير صالح');

        return ['ok' => true, 'processed' => $service->ingest($request->json()->all())];
    }

    public function wasenderWebhook(Request $request, WhatsAppService $service)
    {
        $account = $service->resolveWasenderAccount(
            $request->query('account'),
            $request->header('X-Webhook-Signature')
        );
        abort_unless($account, 401, 'تعذر تحديد قناة WasenderAPI أو التحقق من توقيعها');

        try {
            $processed = $service->ingestWasender($request->json()->all(), $account);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'accepted' => false,
                'processed' => 0,
            ], 503);
        }

        return ['ok' => true, 'accepted' => true, 'processed' => $processed];
    }

    public function send(Request $request, WhatsAppService $service, AuditService $audit)
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:30'], 'body' => ['nullable', 'string', 'max:4096'], 'purpose' => ['required', 'in:service,marketing'], 'campaignName' => ['nullable', 'string', 'max:120'], 'templateName' => ['nullable', 'string', 'max:160'], 'templateParameters' => ['nullable', 'array', 'max:20'], 'whatsappAccountId' => ['nullable', 'uuid', 'exists:whatsapp_accounts,id'], 'conversationId' => ['nullable', 'uuid', 'exists:conversations,id'], 'dedupeKey' => ['nullable', 'string', 'max:160']]);
        $permission = $data['purpose'] === 'marketing' ? 'marketing:send' : 'messages:send';
        abort_unless($request->user()?->hasPermission($permission), 403, 'لا تملك صلاحية إرسال هذا النوع من الرسائل');
        $outbox = $service->queue($data);
        SendWhatsAppMessage::dispatch($outbox->id);
        $audit->record($request, 'whatsapp.queued', 'outbox_message', $outbox, ['purpose' => $outbox->purpose]);

        return response()->json(['ok' => true, 'message' => ['id' => $outbox->id, 'status' => $outbox->status]], 202);
    }
}
