<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function create(array $data): Booking
    {
        return DB::transaction(function () use ($data) {
            $product = Product::query()->where(fn ($q) => $q->where('id', $data['productId'])->orWhere('code', $data['productId']))->where('status', 'active')->lockForUpdate()->first();
            if (! $product) {
                throw ValidationException::withMessages(['productId' => 'الخدمة غير متاحة']);
            }

            $taken = Booking::query()->where('product_id', $product->id)->whereDate('scheduled_date', $data['scheduledDate'])->whereNotIn('status', ['cancelled', 'failed'])->lockForUpdate()->count();
            if ($taken >= $product->daily_capacity) {
                throw ValidationException::withMessages(['scheduledDate' => 'اكتملت السعة لهذا اليوم، اختر موعدًا آخر']);
            }

            $phone = $this->normalizePhone($data['customerPhone']);
            $customer = Customer::query()->updateOrCreate(['phone' => $phone], [
                'name' => $data['customerName'], 'marketing_consent' => (bool) ($data['marketingConsent'] ?? false),
                'source' => $data['source'] ?? 'website', 'utm_source' => $data['utmSource'] ?? null, 'utm_medium' => $data['utmMedium'] ?? null, 'utm_campaign' => $data['utmCampaign'] ?? null,
            ]);

            return Booking::query()->create([
                'public_reference' => 'UMR-'.now()->format('ymd').'-'.strtoupper(Str::random(6)), 'customer_id' => $customer->id, 'product_id' => $product->id,
                'beneficiary_name' => $data['beneficiaryName'], 'scheduled_date' => $data['scheduledDate'], 'slot_number' => $taken + 1,
                'status' => 'awaiting_payment', 'amount_halalas' => $product->price_halalas, 'currency' => $product->currency,
                'public_access_token' => Str::random(64), 'notification_status' => ($data['serviceNotificationConsent'] ?? false) ? 'consented' : 'not_consented',
            ]);
        }, 3);
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '05')) {
            $digits = '966'.substr($digits, 1);
        }
        if (str_starts_with($digits, '5') && strlen($digits) === 9) {
            $digits = '966'.$digits;
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw ValidationException::withMessages(['customerPhone' => 'رقم الجوال غير صالح']);
        }

        return '+'.$digits;
    }
}
