<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $q = Ticket::query()->with('customer');
        $this->scope($q, $request);

        return ['ok' => true, 'tickets' => $q->latest()->limit(500)->get()->map(fn ($t) => $this->row($t))];
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:200'], 'category' => ['required', 'string', 'max:80'], 'description' => ['required', 'string', 'max:4000'], 'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])], 'customerId' => ['nullable', 'uuid', 'exists:customers,id'], 'conversationId' => ['nullable', 'uuid', 'exists:conversations,id'], 'assignedUserId' => ['nullable', 'uuid', 'exists:users,id']]);
        $this->authorizeAssignee($request, $data['assignedUserId'] ?? null);
        $t = Ticket::query()->create(['company_id' => $request->user()->company_id, 'reference' => 'TKT-'.now()->format('ymd').'-'.strtoupper(Str::random(5)), 'subject' => $data['subject'], 'category' => $data['category'], 'description' => $data['description'], 'priority' => $data['priority'], 'customer_id' => $data['customerId'] ?? null, 'conversation_id' => $data['conversationId'] ?? null, 'assigned_user_id' => $data['assignedUserId'] ?? $request->user()->id, 'status' => 'open', 'due_at' => now()->addHours($data['priority'] === 'urgent' ? 2 : 24)]);
        $audit->record($request, 'ticket.created', 'ticket', $t);

        return response()->json(['ok' => true, 'ticket' => $this->row($t)], 201);
    }

    public function update(Request $request, Ticket $ticket, AuditService $audit)
    {
        $this->authorizeRow($request, $ticket);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'pending', 'resolved', 'closed'])], 'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])], 'assignedUserId' => ['sometimes', 'nullable', 'uuid', 'exists:users,id']]);
        if (array_key_exists('assignedUserId', $data)) {
            $this->authorizeAssignee($request, $data['assignedUserId']);
        }
        $ticket->update(['status' => $data['status'] ?? $ticket->status, 'priority' => $data['priority'] ?? $ticket->priority, 'assigned_user_id' => array_key_exists('assignedUserId', $data) ? $data['assignedUserId'] : $ticket->assigned_user_id, 'resolved_at' => in_array($data['status'] ?? '', ['resolved', 'closed'], true) ? now() : $ticket->resolved_at]);
        $audit->record($request, 'ticket.updated', 'ticket', $ticket, $data);

        return ['ok' => true, 'ticket' => $this->row($ticket->fresh())];
    }

    private function scope(Builder $q, Request $r): void
    {
        if (! in_array($r->user()->role, ['admin', 'manager', 'analyst'], true)) {
            $q->where(fn ($x) => $x->where('assigned_user_id', $r->user()->id)->orWhereNull('assigned_user_id'));
        }
    }

    private function authorizeRow(Request $r, Ticket $t): void
    {
        abort_unless(in_array($r->user()->role, ['admin', 'manager'], true) || $t->assigned_user_id === $r->user()->id || $t->assigned_user_id === null, 403, 'التذكرة خارج نطاقك');
    }

    private function row(Ticket $t): array
    {
        return ['id' => $t->id, 'reference' => $t->reference, 'customerId' => $t->customer_id, 'customerName' => $t->customer?->name, 'subject' => $t->subject, 'category' => $t->category, 'description' => $t->description, 'status' => $t->status, 'priority' => $t->priority, 'assignedUserId' => $t->assigned_user_id, 'dueAt' => $t->due_at?->toIso8601String(), 'resolvedAt' => $t->resolved_at?->toIso8601String(), 'createdAt' => $t->created_at?->toIso8601String()];
    }

    private function authorizeAssignee(Request $request, ?string $assigneeId): void
    {
        if (! $assigneeId || in_array($request->user()->role, ['admin', 'manager'], true)) {
            return;
        }
        $assignee = User::query()->where('status', 'active')->findOrFail($assigneeId);
        abort_unless($assignee->department === $request->user()->department, 403, 'لا يمكن الإسناد خارج القسم');
    }
}
