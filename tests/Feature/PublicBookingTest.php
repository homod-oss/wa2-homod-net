<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Product;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    private function product(int $capacity = 2): Product
    {
        return Product::query()->create(['code' => 'umrah-badal', 'name' => 'عمرة البدل', 'category' => 'service', 'price_halalas' => 30000, 'currency' => 'SAR', 'daily_capacity' => $capacity, 'status' => 'active']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['customerName' => 'أحمد محمد', 'customerPhone' => '0500000001', 'beneficiaryName' => 'محمد أحمد', 'productId' => 'umrah-badal', 'scheduledDate' => now()->addDays(5)->format('Y-m-d'), 'serviceNotificationConsent' => true, 'marketingConsent' => false, 'priceHalalas' => 1], $extra);
    }

    public function test_products_and_monthly_availability_are_public(): void
    {
        $this->product(3);
        $this->getJson('/api/products')->assertOk()->assertJsonPath('products.0.id', 'umrah-badal')->assertJsonPath('products.0.priceHalalas', 30000);
        $this->getJson('/api/availability?productId=umrah-badal&month='.now()->addDays(5)->format('Y-m'))->assertOk()->assertJsonStructure(['days' => [['date', 'capacity', 'booked', 'availableSlots']]]);
    }

    public function test_booking_uses_server_price_and_returns_private_status_token(): void
    {
        $this->product();
        $response = $this->postJson('/api/bookings', $this->payload())->assertCreated()->assertJsonPath('booking.amountHalalas', 30000);
        $booking = Booking::query()->firstOrFail();
        $this->assertNotSame('1', (string) $booking->amount_halalas);
        $token = $response->json('booking.statusToken');
        $this->getJson('/api/bookings/status/'.$token)->assertOk()->assertJsonPath('booking.reference', $booking->public_reference);
    }

    public function test_service_notification_consent_is_required(): void
    {
        $this->product();
        $this->postJson('/api/bookings', $this->payload(['serviceNotificationConsent' => false]))->assertUnprocessable()->assertJsonValidationErrors('serviceNotificationConsent');
    }

    public function test_daily_capacity_cannot_be_oversold(): void
    {
        $this->product(1);
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $this->postJson('/api/bookings', $this->payload(['customerPhone' => '0500000002']))->assertUnprocessable()->assertJsonValidationErrors('scheduledDate');
        $this->assertDatabaseCount('bookings', 1);
    }
}
