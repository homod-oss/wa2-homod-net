<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Booking;
use App\Models\WhatsappAccount;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function store(Request $request, BookingService $service)
    {
        $data = $request->validate(['customerName' => ['required', 'string', 'max:160'], 'customerPhone' => ['required', 'string', 'max:30'], 'beneficiaryName' => ['required', 'string', 'max:160'], 'productId' => ['required', 'string', 'max:50'], 'scheduledDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'serviceNotificationConsent' => ['accepted'], 'marketingConsent' => ['sometimes', 'boolean'], 'source' => ['sometimes', 'string', 'max:80'], 'utmSource' => ['sometimes', 'nullable', 'string', 'max:120'], 'utmMedium' => ['sometimes', 'nullable', 'string', 'max:120'], 'utmCampaign' => ['sometimes', 'nullable', 'string', 'max:120']]);
        $booking = $service->create($data);

        return response()->json(['ok' => true, 'booking' => $this->row($booking)], 201);
    }

    public function index(Request $request)
    {
        $bookings = Booking::query()->with(['customer', 'product'])->latest()->limit(500)->get();

        return ['ok' => true, 'bookings' => $bookings->map(fn ($b) => $this->row($b, true))];
    }

    public function status(string $token)
    {
        $booking = Booking::query()->with('product')->where('public_access_token', $token)->firstOrFail();

        return ['ok' => true, 'booking' => $this->row($booking)];
    }

    public function complete(Request $request, Booking $booking, AuditService $audit, WhatsAppService $whatsApp)
    {
        abort_unless(in_array($booking->status, ['paid', 'scheduled', 'in_progress'], true), 422, 'لا يمكن إتمام هذا الحجز بحالته الحالية');
        $booking->update(['status' => 'completed', 'completed_at' => now(), 'certificate_token' => $booking->certificate_token ?: Str::random(64), 'certificate_url' => null]);
        $booking->update(['certificate_url' => url('/certificate/'.$booking->certificate_token)]);

        $booking->load('customer');
        if ($booking->notification_status !== 'consented') {
            $booking->update(['certificate_notification_status' => 'not_consented']);
        } else {
            $account = WhatsappAccount::query()->where('status', 'active')->whereNotNull('certificate_template')->orderByDesc('is_default')->first();
            if (! $account) {
                $booking->update(['certificate_notification_status' => 'not_configured', 'certificate_notification_error' => 'لا يوجد رقم واتساب نشط بقالب شهادة معتمد']);
            } else {
                try {
                    $outbox = $whatsApp->queue([
                        'to' => $booking->customer->phone,
                        'purpose' => 'service',
                        'templateName' => $account->certificate_template,
                        'templateParameters' => [$booking->beneficiary_name, $booking->certificate_url],
                        'whatsappAccountId' => $account->id,
                        'bookingId' => $booking->id,
                        'dedupeKey' => 'booking-certificate-'.$booking->id,
                    ]);
                    SendWhatsAppMessage::dispatch($outbox->id);
                    $booking->update(['certificate_notification_status' => 'queued', 'certificate_notification_error' => null]);
                } catch (\Throwable $e) {
                    report($e);
                    $booking->update(['certificate_notification_status' => 'failed', 'certificate_notification_error' => mb_substr($e->getMessage(), 0, 1000)]);
                }
            }
        }
        $audit->record($request, 'booking.completed', 'booking', $booking);

        return ['ok' => true, 'booking' => $this->row($booking->fresh())];
    }

    private function row(Booking $b, bool $admin = false): array
    {
        $row = ['id' => $b->id, 'reference' => $b->public_reference, 'publicReference' => $b->public_reference, 'beneficiaryName' => $b->beneficiary_name, 'scheduledDate' => $b->scheduled_date?->format('Y-m-d'), 'status' => $b->status, 'amountHalalas' => $b->amount_halalas, 'currency' => $b->currency, 'certificateUrl' => $b->certificate_url, 'certificateNotificationStatus' => $b->certificate_notification_status, 'statusToken' => $b->public_access_token, 'statusUrl' => url('/api/bookings/status/'.$b->public_access_token), 'completedAt' => $b->completed_at?->toIso8601String()];
        if ($admin) {
            $row += ['customerId' => $b->customer_id, 'customerName' => $b->customer?->name, 'customerPhone' => $b->customer?->phone, 'productName' => $b->product?->name, 'createdAt' => $b->created_at?->toIso8601String()];
        }

        return $row;
    }
}
