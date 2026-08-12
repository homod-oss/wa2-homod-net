<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\OutboxMessage;
use App\Models\WhatsappAccount;

class MarketingController extends Controller
{
    public function audience()
    {
        $eligible = Customer::query()->where('marketing_consent', true)->whereNull('whatsapp_opt_out_at')->whereNull('whatsapp_marketing_opt_out_at');

        return ['ok' => true, 'audience' => (clone $eligible)->orderBy('name')->limit(5000)->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'source' => $c->source, 'marketingConsent' => true]), 'channels' => WhatsappAccount::query()->where('status', 'active')->get()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'phoneNumber' => $a->phone_number, 'department' => $a->department]), 'summary' => ['total' => Customer::query()->count(), 'eligible' => (clone $eligible)->count(), 'optedOut' => Customer::query()->where(fn ($q) => $q->whereNotNull('whatsapp_opt_out_at')->orWhereNotNull('whatsapp_marketing_opt_out_at'))->count(), 'sent' => OutboxMessage::query()->where('purpose', 'marketing')->whereIn('status', ['sent', 'delivered', 'read'])->count()]];
    }
}
