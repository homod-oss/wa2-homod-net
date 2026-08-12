<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Services\AuditService;
use Illuminate\Http\Request;

class PartnerController extends Controller
{
    public function index()
    {
        return ['ok' => true, 'partners' => Partner::query()->latest()->get()->map(fn ($p) => $this->row($p))];
    }

    public function store(Request $r, AuditService $audit)
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:160'], 'type' => ['required', 'string', 'max:80'], 'contactName' => ['nullable', 'string', 'max:160'], 'contactPhone' => ['nullable', 'string', 'max:30'], 'contactEmail' => ['nullable', 'email'], 'commissionType' => ['nullable', 'in:fixed,percentage'], 'commissionValue' => ['nullable', 'integer', 'min:0'], 'status' => ['nullable', 'in:active,inactive']]);
        $p = Partner::query()->create(['name' => $d['name'], 'type' => $d['type'], 'contact_name' => $d['contactName'] ?? null, 'contact_phone' => $d['contactPhone'] ?? null, 'contact_email' => $d['contactEmail'] ?? null, 'commission_type' => $d['commissionType'] ?? 'fixed', 'commission_value' => $d['commissionValue'] ?? 0, 'status' => $d['status'] ?? 'active']);
        $audit->record($r, 'partner.created', 'partner', $p);

        return response()->json(['ok' => true, 'partner' => $this->row($p)], 201);
    }

    public function update(Request $r, Partner $partner, AuditService $audit)
    {
        $d = $r->validate(['name' => ['sometimes', 'string', 'max:160'], 'status' => ['sometimes', 'in:active,inactive']]);
        $partner->update($d);
        $audit->record($r, 'partner.updated', 'partner', $partner, $d);

        return ['ok' => true, 'partner' => $this->row($partner)];
    }

    private function row(Partner $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'contactName' => $p->contact_name, 'contactPhone' => $p->contact_phone, 'status' => $p->status, 'commissionType' => $p->commission_type, 'commissionValue' => $p->commission_value, 'contractEndsAt' => $p->contract_ends_at?->toIso8601String()];
    }
}
