<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $q = Lead::query()->with('customer');
        $this->scope($q, $request);

        return ['ok' => true, 'leads' => $q->latest()->limit(500)->get()->map(fn ($l) => $this->row($l))];
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'stage' => ['required', Rule::in(['new', 'qualified', 'proposal', 'payment', 'won', 'lost'])], 'source' => ['nullable', 'string', 'max:80'], 'customerId' => ['nullable', 'uuid', 'exists:customers,id'], 'expectedValueHalalas' => ['nullable', 'integer', 'min:0'], 'nextAction' => ['nullable', 'string', 'max:500'], 'nextActionAt' => ['nullable', 'date']]);
        $l = Lead::query()->create(['title' => $data['title'], 'stage' => $data['stage'], 'source' => $data['source'] ?? null, 'customer_id' => $data['customerId'] ?? null, 'owner_user_id' => $request->user()->id, 'expected_value_halalas' => $data['expectedValueHalalas'] ?? 0, 'next_action' => $data['nextAction'] ?? null, 'next_action_at' => $data['nextActionAt'] ?? null]);
        DB::table('lead_stage_history')->insert(['id' => (string) Str::uuid(), 'lead_id' => $l->id, 'to_stage' => $l->stage, 'actor_user_id' => $request->user()->id, 'created_at' => now()]);
        $audit->record($request, 'lead.created', 'lead', $l);

        return response()->json(['ok' => true, 'lead' => $this->row($l)], 201);
    }

    public function update(Request $request, Lead $lead, AuditService $audit)
    {
        $this->authorizeRow($request, $lead);
        $data = $request->validate(['stage' => ['sometimes', Rule::in(['new', 'qualified', 'proposal', 'payment', 'won', 'lost'])], 'nextAction' => ['sometimes', 'nullable', 'string', 'max:500'], 'nextActionAt' => ['sometimes', 'nullable', 'date'], 'ownerUserId' => ['sometimes', 'nullable', 'uuid', 'exists:users,id'], 'lostReason' => ['sometimes', 'nullable', 'string', 'max:500']]);
        if (isset($data['ownerUserId']) && ! in_array($request->user()->role, ['admin', 'manager'], true)) {
            $owner = User::query()->where('status', 'active')->findOrFail($data['ownerUserId']);
            abort_unless($owner->department === $request->user()->department, 403, 'لا يمكن نقل الفرصة خارج القسم');
        }
        $before = $lead->stage;
        $lead->update(['stage' => $data['stage'] ?? $lead->stage, 'next_action' => array_key_exists('nextAction', $data) ? $data['nextAction'] : $lead->next_action, 'next_action_at' => array_key_exists('nextActionAt', $data) ? $data['nextActionAt'] : $lead->next_action_at, 'owner_user_id' => array_key_exists('ownerUserId', $data) ? $data['ownerUserId'] : $lead->owner_user_id, 'lost_reason' => array_key_exists('lostReason', $data) ? $data['lostReason'] : $lead->lost_reason]);
        if (isset($data['stage']) && $data['stage'] !== $before) {
            DB::table('lead_stage_history')->insert(['id' => (string) Str::uuid(), 'lead_id' => $lead->id, 'from_stage' => $before, 'to_stage' => $lead->stage, 'actor_user_id' => $request->user()->id, 'created_at' => now()]);
        }$audit->record($request, 'lead.updated', 'lead', $lead, $data);

        return ['ok' => true, 'lead' => $this->row($lead->fresh())];
    }

    private function scope(Builder $q, Request $r): void
    {
        if (! in_array($r->user()->role, ['admin', 'manager', 'analyst'], true)) {
            $q->where(fn ($x) => $x->where('owner_user_id', $r->user()->id)->orWhereNull('owner_user_id'));
        }
    }

    private function authorizeRow(Request $r, Lead $l): void
    {
        abort_unless(in_array($r->user()->role, ['admin', 'manager'], true) || $l->owner_user_id === $r->user()->id || $l->owner_user_id === null, 403, 'الفرصة خارج نطاقك');
    }

    private function row(Lead $l): array
    {
        return ['id' => $l->id, 'customerId' => $l->customer_id, 'customerName' => $l->customer?->name, 'title' => $l->title, 'stage' => $l->stage, 'source' => $l->source, 'ownerUserId' => $l->owner_user_id, 'expectedValueHalalas' => $l->expected_value_halalas, 'nextAction' => $l->next_action, 'nextActionAt' => $l->next_action_at?->toIso8601String(), 'lostReason' => $l->lost_reason, 'createdAt' => $l->created_at?->toIso8601String()];
    }
}
