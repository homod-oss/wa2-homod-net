<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referral;

class ReferralController extends Controller
{
    public function index()
    {
        return ['ok' => true, 'referrals' => Referral::query()->latest()->get()->map(fn ($r) => ['id' => $r->id, 'referralCode' => $r->referral_code, 'partnerId' => $r->partner_id, 'customerId' => $r->customer_id, 'leadId' => $r->lead_id, 'bookingId' => $r->booking_id, 'status' => $r->status, 'commissionHalalas' => $r->commission_halalas, 'createdAt' => $r->created_at?->toIso8601String()])];
    }
}
