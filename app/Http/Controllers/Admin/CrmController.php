<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CrmController extends Controller
{
    public function index(Request $r)
    {
        $q = Customer::query()->withCount(['conversations', 'tickets', 'bookings'])->when($r->filled('search'), fn ($q) => $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->query('search').'%')->orWhere('phone', 'like', '%'.$r->query('search').'%')))->when($r->filled('stage'), fn ($q) => $q->where('lifecycle_stage', $r->query('stage')));

        return ['ok' => true, 'customers' => $q->latest('last_contact_at')->limit(1000)->get()];
    }

    public function update(Request $r, Customer $customer, AuditService $audit)
    {
        abort_unless($r->user()->canAccessCompany($customer->company_id), 403);
        $d = $r->validate(['name' => 'sometimes|string|max:160', 'country' => 'nullable|string|max:80', 'language' => 'nullable|string|max:12', 'lifecycleStage' => ['sometimes', Rule::in(['new', 'interested', 'quotation', 'negotiation', 'paid', 'completed', 'lost'])], 'tags' => 'array|max:30', 'internalNotes' => 'nullable|string|max:5000', 'marketingConsent' => 'boolean']);
        $customer->update(['name' => $d['name'] ?? $customer->name, 'country' => $d['country'] ?? $customer->country, 'language' => $d['language'] ?? $customer->language, 'lifecycle_stage' => $d['lifecycleStage'] ?? $customer->lifecycle_stage, 'tags' => $d['tags'] ?? $customer->tags, 'internal_notes' => $d['internalNotes'] ?? $customer->internal_notes, 'marketing_consent' => $d['marketingConsent'] ?? $customer->marketing_consent]);
        $audit->record($r, 'customer.updated', 'customer', $customer, $d);

        return ['ok' => true, 'customer' => $customer];
    }
}
