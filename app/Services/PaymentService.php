<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function checkout(Booking $booking, string $idempotencyKey): Payment
    {
        if ($payment = Payment::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $payment;
        }
        if ($booking->status !== 'awaiting_payment') {
            throw ValidationException::withMessages(['bookingId' => 'الحجز لا يقبل دفعة جديدة']);
        }
        if (blank(config('services.payment.api_url')) && app()->environment('production')) {
            throw ValidationException::withMessages(['gateway' => 'بوابة الدفع غير مهيأة على السيرفر']);
        }

        $payment = Payment::query()->create(['booking_id' => $booking->id, 'provider' => config('services.payment.provider'), 'idempotency_key' => $idempotencyKey, 'status' => 'pending', 'amount_halalas' => $booking->amount_halalas, 'currency' => $booking->currency]);
        if (blank(config('services.payment.api_url'))) {
            $payment->update(['provider_payment_id' => 'demo-'.$payment->id, 'checkout_url' => url('/payment/callback?payment='.$payment->id.'&demo=1')]);

            return $payment->fresh();
        }
        try {
            $data = Http::timeout(20)->withToken(config('services.payment.secret_key'))->withHeaders(['Idempotency-Key' => $idempotencyKey])->post(rtrim(config('services.payment.api_url'), '/').'/payments', [
                'amount' => $booking->amount_halalas, 'currency' => $booking->currency, 'reference' => $booking->public_reference,
                'callback_url' => url('/payment/callback'), 'webhook_url' => url('/api/payments/webhook'),
            ])->throw()->json();
            $payment->update(['provider_payment_id' => $data['id'] ?? null, 'checkout_url' => $data['checkout_url'] ?? null]);
            if (blank($payment->checkout_url)) {
                throw new \RuntimeException('Missing checkout_url');
            }

            return $payment->fresh();
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed']);
            throw ValidationException::withMessages(['gateway' => 'تعذر الاتصال ببوابة الدفع']);
        }
    }

    public function validWebhook(string $raw, ?string $signature): bool
    {
        $secret = (string) config('services.payment.webhook_secret');

        return $secret !== '' && is_string($signature) && hash_equals(hash_hmac('sha256', $raw, $secret), preg_replace('/^sha256=/', '', $signature));
    }
}
