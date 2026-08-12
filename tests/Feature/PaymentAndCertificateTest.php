<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentAndCertificateTest extends TestCase
{
    private function booking(string $status = 'awaiting_payment'): Booking
    {
        $p = Product::query()->create(['code' => 'umrah-badal', 'name' => 'عمرة البدل', 'category' => 'service', 'price_halalas' => 30000, 'currency' => 'SAR', 'daily_capacity' => 10, 'status' => 'active']);
        $c = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);

        return Booking::query()->create(['public_reference' => 'UMR-TEST-001', 'customer_id' => $c->id, 'product_id' => $p->id, 'beneficiary_name' => 'محمد', 'scheduled_date' => now()->addDays(2), 'slot_number' => 1, 'status' => $status, 'amount_halalas' => 30000, 'currency' => 'SAR', 'public_access_token' => Str::random(64), 'notification_status' => 'consented']);
    }

    public function test_checkout_is_idempotent_and_amount_comes_from_booking(): void
    {
        $booking = $this->booking();
        $headers = ['Idempotency-Key' => 'booking-'.$booking->id];
        $first = $this->postJson('/api/payments/create', ['bookingId' => $booking->id], $headers)->assertOk()->assertJsonPath('payment.amountHalalas', 30000);
        $second = $this->postJson('/api/payments/create', ['bookingId' => $booking->id], $headers)->assertOk();
        $this->assertSame($first->json('payment.id'), $second->json('payment.id'));
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_signed_payment_webhook_marks_booking_paid_once(): void
    {
        $booking = $this->booking();
        $payment = Payment::query()->create(['booking_id' => $booking->id, 'provider' => 'custom', 'provider_payment_id' => 'pay-1', 'idempotency_key' => 'key-1', 'status' => 'pending', 'amount_halalas' => 30000, 'currency' => 'SAR']);
        config(['services.payment.webhook_secret' => 'hook-secret']);
        $payload = json_encode(['id' => 'evt-1', 'payment_id' => 'pay-1', 'status' => 'paid']);
        $signature = hash_hmac('sha256', $payload, 'hook-secret');
        $this->call('POST', '/api/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $booking->fresh()->status);
        $this->call('POST', '/api/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk()->assertJsonPath('duplicate', true);
    }

    public function test_invalid_payment_signature_is_rejected(): void
    {
        config(['services.payment.webhook_secret' => 'hook-secret']);
        $this->withHeader('X-Signature', 'bad')->postJson('/api/payments/webhook', ['id' => 'evt'])->assertUnauthorized();
    }

    public function test_authorized_operations_user_can_complete_and_issue_certificate(): void
    {
        $booking = $this->booking('paid');
        $user = User::factory()->create(['role' => 'operations', 'department' => 'operations']);
        $response = $this->actingAs($user)->postJson('/api/admin/bookings/'.$booking->id.'/complete')->assertOk()->assertJsonPath('booking.status', 'completed');
        $url = $response->json('booking.certificateUrl');
        $this->assertNotEmpty($url);
        $path = parse_url($url, PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('شهادة إتمام عمرة البدل');
    }

    public function test_completion_queues_certificate_using_approved_whatsapp_template(): void
    {
        Queue::fake();
        $booking = $this->booking('paid');
        $account = WhatsappAccount::query()->create(['name' => 'الشهادات', 'department' => 'operations', 'phone_number' => '+966500000000', 'phone_number_id' => '100001', 'status' => 'active', 'is_default' => true, 'certificate_template' => 'umrah_certificate_ar']);
        $user = User::factory()->create(['role' => 'operations', 'department' => 'operations']);
        $this->actingAs($user)->postJson('/api/admin/bookings/'.$booking->id.'/complete')->assertOk()->assertJsonPath('booking.certificateNotificationStatus', 'queued');
        $this->assertDatabaseHas('outbox_messages', ['booking_id' => $booking->id, 'whatsapp_account_id' => $account->id, 'template_name' => 'umrah_certificate_ar', 'status' => 'pending']);
        Queue::assertPushed(SendWhatsAppMessage::class);
    }
}
