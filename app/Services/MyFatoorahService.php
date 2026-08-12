<?php

namespace App\Services;

use App\Models\IntegrationConnection;
use App\Models\SalesInvoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MyFatoorahService
{
    public function test(IntegrationConnection $connection): void
    {
        $this->client($connection)->get($this->baseUrl($connection).'/v2/GetCountries')->throw();
    }

    public function createPayment(IntegrationConnection $connection, SalesInvoice $invoice): array
    {
        $invoice->loadMissing('order.customer');
        $customer = $invoice->order?->customer;
        $response = $this->client($connection)->post($this->baseUrl($connection).'/v2/SendPayment', [
            'CustomerName' => $customer?->name ?: 'Customer',
            'InvoiceValue' => round($invoice->amount_halalas / 100, 2),
            'NotificationOption' => 'LNK',
            'DisplayCurrencyIso' => $invoice->currency,
            'CallBackUrl' => route('payments.myfatoorah.callback', ['invoice' => $invoice->id]),
            'ErrorUrl' => route('payments.myfatoorah.callback', ['invoice' => $invoice->id, 'failed' => 1]),
            'Language' => strtoupper((string) (($connection->encrypted_config ?? [])['language'] ?? 'AR')),
            'CustomerReference' => $invoice->reference,
            'UserDefinedField' => $invoice->id,
        ])->throw()->json();

        if (! ($response['IsSuccess'] ?? false) || blank(data_get($response, 'Data.InvoiceURL'))) {
            throw new RuntimeException((string) ($response['Message'] ?? 'لم تُرجع ماي فاتورة رابط دفع صالحًا'));
        }

        return [
            'invoice_id' => (string) data_get($response, 'Data.InvoiceId'),
            'url' => (string) data_get($response, 'Data.InvoiceURL'),
        ];
    }

    public function paymentStatus(IntegrationConnection $connection, string $key, string $keyType = 'PaymentId'): array
    {
        return $this->client($connection)->retry(3, 500)->post($this->baseUrl($connection).'/v2/GetPaymentStatus', [
            'Key' => $key,
            'KeyType' => $keyType,
        ])->throw()->json();
    }

    public function isPaid(array $response): bool
    {
        return ($response['IsSuccess'] ?? false)
            && strtoupper((string) data_get($response, 'Data.InvoiceStatus')) === 'PAID';
    }

    public function validWebhookSignature(array $payload, string $secret, ?string $signature): bool
    {
        if ($secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        $data = $payload['Data'] ?? [];
        $ordered = [
            'Invoice.Id' => data_get($data, 'Invoice.Id'),
            'Invoice.Status' => data_get($data, 'Invoice.Status'),
            'Transaction.Status' => data_get($data, 'Transaction.Status'),
            'Transaction.PaymentId' => data_get($data, 'Transaction.PaymentId'),
            'Invoice.ExternalIdentifier' => data_get($data, 'Invoice.ExternalIdentifier'),
        ];
        $message = collect($ordered)->map(fn ($value, $key) => $key.'='.($value ?? ''))->implode(',');
        $expected = base64_encode(hash_hmac('sha256', $message, $secret, true));

        return hash_equals($expected, $signature);
    }

    private function client(IntegrationConnection $connection): PendingRequest
    {
        $token = (string) (($connection->encrypted_config ?? [])['api_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('رمز MyFatoorah غير محفوظ');
        }

        return Http::acceptJson()->asJson()->withToken($token)->timeout(30);
    }

    private function baseUrl(IntegrationConnection $connection): string
    {
        return (($connection->encrypted_config ?? [])['mode'] ?? 'test') === 'live'
            ? 'https://api.myfatoorah.com'
            : 'https://apitest.myfatoorah.com';
    }
}
