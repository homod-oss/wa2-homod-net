<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Services\MyFatoorahService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SalesWebhookController extends Controller
{
    public function payment(Request $request, string $company, MyFatoorahService $myFatoorah)
    {
        $connection = IntegrationConnection::query()->withoutGlobalScopes()->where('company_id', $company)->where('category', 'payment')->where('status', 'active')->firstOrFail();
        $config = $connection->encrypted_config ?? [];
        $raw = $request->getContent();
        $payload = $request->json()->all();
        if ($connection->provider === 'myfatoorah') {
            abort_unless($myFatoorah->validWebhookSignature($payload, (string) ($config['webhook_secret'] ?? ''), $request->header('MyFatoorah-Signature')), 401, 'توقيع غير صالح');
            $externalId = (string) (data_get($payload, 'Event.Reference') ?: data_get($payload, 'Data.Transaction.PaymentId') ?: data_get($payload, 'Data.Invoice.Id'));
        } else {
            $signature = (string) $request->header('X-Signature');
            abort_unless(filled($config['webhook_secret'] ?? null) && hash_equals(hash_hmac('sha256', $raw, $config['webhook_secret']), preg_replace('/^sha256=/', '', $signature)), 401, 'توقيع غير صالح');
            $externalId = (string) ($payload['id'] ?? $payload['payment_id'] ?? '');
        }
        if ($externalId && DB::table('webhook_deliveries')->where('provider', $connection->provider)->where('external_id', $externalId)->exists()) {
            return ['ok' => true, 'duplicate' => true];
        }
        DB::transaction(function () use ($company, $connection, $payload, $externalId) {
            DB::table('webhook_deliveries')->insert(['id' => (string) Str::uuid(), 'company_id' => $company, 'provider' => $connection->provider, 'event_type' => (string) ($payload['event'] ?? 'payment.updated'), 'external_id' => $externalId ?: null, 'status' => 'processed', 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'processed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $paid = $connection->provider === 'myfatoorah'
                ? strtoupper((string) data_get($payload, 'Data.Invoice.Status')) === 'PAID' && strtoupper((string) data_get($payload, 'Data.Transaction.Status')) === 'SUCCESS'
                : in_array($payload['status'] ?? null, ['paid', 'succeeded', 'captured'], true);
            if ($paid) {
                $providerId = $connection->provider === 'myfatoorah' ? (string) data_get($payload, 'Data.Invoice.Id') : $externalId;
                $reference = $connection->provider === 'myfatoorah' ? (string) data_get($payload, 'Data.Invoice.ExternalIdentifier') : ($payload['reference'] ?? '');
                $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $company)->where(fn ($q) => $q->where('provider_payment_id', $providerId)->orWhere('reference', $reference))->lockForUpdate()->first();
                if ($invoice && $invoice->status !== 'paid') {
                    $invoice->update(['status' => 'paid', 'paid_at' => now()]);
                    SalesOrder::query()->withoutGlobalScopes()->where('id', $invoice->sales_order_id)->update(['status' => 'paid', 'paid_halalas' => $invoice->amount_halalas]);
                }
            }
        });

        return ['ok' => true];
    }
}
