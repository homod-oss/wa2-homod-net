<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\IntegrationEvent;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function create(Request $request, PaymentService $service)
    {
        $data = $request->validate(['bookingId' => ['required', 'uuid', 'exists:bookings,id']]);
        $booking = Booking::query()->findOrFail($data['bookingId']);
        $key = $request->header('Idempotency-Key') ?: 'booking-'.$booking->id;
        abort_if(strlen($key) > 160, 422, 'Idempotency-Key طويل جدًا');
        $payment = $service->checkout($booking, $key);

        return ['ok' => true, 'payment' => ['id' => $payment->id, 'status' => $payment->status, 'amountHalalas' => $payment->amount_halalas, 'currency' => $payment->currency, 'checkoutUrl' => $payment->checkout_url]];
    }

    public function webhook(Request $request, PaymentService $service)
    {
        $raw = $request->getContent();
        abort_unless($service->validWebhook($raw, $request->header('X-Signature') ?: $request->header('X-Payment-Signature')), 401, 'توقيع webhook غير صالح');
        $payload = $request->json()->all();
        $external = (string) ($payload['id'] ?? $payload['event_id'] ?? '');
        abort_if($external === '', 422, 'معرف الحدث مطلوب');
        $event = IntegrationEvent::query()->firstOrCreate(['provider' => 'payment', 'external_event_id' => $external], ['event_type' => $payload['type'] ?? 'payment.updated', 'payload_hash' => hash('sha256', $raw), 'payload' => $payload, 'status' => 'received']);
        if (! $event->wasRecentlyCreated) {
            return ['ok' => true, 'duplicate' => true];
        }
        DB::transaction(function () use ($payload, $event) {
            $payment = Payment::query()->where('provider_payment_id', $payload['payment_id'] ?? $payload['data']['id'] ?? null)->lockForUpdate()->firstOrFail();
            $status = $payload['status'] ?? $payload['data']['status'] ?? 'pending';
            if (in_array($status, ['paid', 'succeeded', 'completed'], true)) {
                $payment->update(['status' => 'paid', 'paid_at' => now()]);
                $payment->booking()->update(['status' => 'paid']);
            } elseif (in_array($status, ['failed', 'cancelled'], true)) {
                $payment->update(['status' => $status]);
            } $event->update(['status' => 'processed', 'processed_at' => now()]);
        });

        return ['ok' => true];
    }

    public function callback(Request $request)
    {
        if ($request->boolean('demo') && ! app()->environment('production')) {
            $payment = Payment::query()->findOrFail($request->query('payment'));
            $payment->update(['status' => 'paid', 'paid_at' => now()]);
            $payment->booking()->update(['status' => 'paid']);
        }

        return view('payment-callback', ['paymentId' => $request->query('payment')]);
    }
}
