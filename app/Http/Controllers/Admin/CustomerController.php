<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function show(Request $request, Customer $customer)
    {
        $user = $request->user();
        if (! in_array($user->role, ['admin', 'manager', 'analyst', 'operations'], true)) {
            $conversationAccess = $customer->conversations()->where(fn ($q) => $q->where('assigned_user_id', $user->id)->orWhere(fn ($x) => $x->whereNull('assigned_user_id')->where('department', $user->department)))->exists();
            $recordAccess = match ($user->role) {
                'customer_service' => $customer->tickets()->where(fn ($q) => $q->where('assigned_user_id', $user->id)->orWhereNull('assigned_user_id'))->exists(),
                'sales' => $customer->leads()->where(fn ($q) => $q->where('owner_user_id', $user->id)->orWhereNull('owner_user_id'))->exists(),
                default => false,
            };
            abort_unless($conversationAccess || $recordAccess, 403, 'ملف العميل خارج نطاقك');
        }
        $bookings = $customer->bookings()->latest()->get();

        return ['ok' => true, 'customer' => ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email, 'marketingConsent' => $customer->marketing_consent, 'source' => $customer->source, 'createdAt' => $customer->created_at?->toIso8601String()], 'bookings' => $bookings->map(fn ($b) => ['id' => $b->id, 'status' => $b->status, 'scheduledDate' => $b->scheduled_date?->format('Y-m-d'), 'amountHalalas' => $b->amount_halalas, 'createdAt' => $b->created_at?->toIso8601String()]), 'payments' => Payment::query()->whereIn('booking_id', $bookings->pluck('id'))->latest()->get()->map(fn ($p) => ['id' => $p->id, 'status' => $p->status, 'amountHalalas' => $p->amount_halalas, 'createdAt' => $p->created_at?->toIso8601String()]), 'conversations' => $customer->conversations()->latest()->get()->map(fn ($c) => ['id' => $c->id, 'status' => $c->status, 'channel' => $c->channel, 'updatedAt' => $c->updated_at?->toIso8601String()]), 'tickets' => $customer->tickets()->latest()->get()->map(fn ($t) => ['id' => $t->id, 'subject' => $t->subject, 'status' => $t->status, 'updatedAt' => $t->updated_at?->toIso8601String()])];
    }
}
