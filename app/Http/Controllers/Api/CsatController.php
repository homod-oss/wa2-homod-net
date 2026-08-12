<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CsatResponse;
use Illuminate\Http\Request;

class CsatController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['bookingId' => ['required', 'uuid', 'exists:bookings,id'], 'statusToken' => ['required', 'string', 'max:100'], 'score' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $booking = Booking::query()->where('id', $data['bookingId'])->where('public_access_token', $data['statusToken'])->firstOrFail();
        $response = CsatResponse::query()->updateOrCreate(['booking_id' => $booking->id], ['customer_id' => $booking->customer_id, 'score' => $data['score'], 'comment' => $data['comment'] ?? null, 'channel' => 'web']);

        return response()->json(['ok' => true, 'response' => ['id' => $response->id, 'score' => $response->score]], 201);
    }

    public function index()
    {
        $rows = CsatResponse::query()->latest('created_at')->limit(500)->get();

        return ['ok' => true, 'summary' => ['average' => round((float) $rows->avg('score'), 2), 'responses' => $rows->count()], 'responses' => $rows->map(fn ($r) => ['id' => $r->id, 'score' => $r->score, 'comment' => $r->comment, 'createdAt' => $r->created_at?->toIso8601String()])];
    }
}
