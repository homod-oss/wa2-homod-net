<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['productId' => ['required', 'string', 'max:50'], 'month' => ['required', 'date_format:Y-m']]);
        $product = Product::query()->where(fn ($q) => $q->where('code', $data['productId'])->orWhere('id', $data['productId']))->where('status', 'active')->firstOrFail();
        $start = CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfMonth();
        $end = $start->endOfMonth();
        $counts = Booking::query()->where('product_id', $product->id)->whereBetween('scheduled_date', [$start, $end])->whereNotIn('status', ['cancelled', 'failed'])->selectRaw('scheduled_date, count(*) total')->groupBy('scheduled_date')->pluck('total', 'scheduled_date');
        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $days[] = ['date' => $key, 'capacity' => $product->daily_capacity, 'booked' => (int) ($counts[$key] ?? 0), 'availableSlots' => max(0, $product->daily_capacity - (int) ($counts[$key] ?? 0))];
        }

        return ['ok' => true, 'productId' => $product->code, 'month' => $data['month'], 'days' => $days];
    }
}
