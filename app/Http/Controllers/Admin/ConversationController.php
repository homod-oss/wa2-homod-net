<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ConversationAssignmentService;
use App\Services\NodeMediaService;
use App\Services\WhatsAppService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ConversationController extends Controller
{
    public function index(Request $r)
    {
        $q = Conversation::query()->with(['customer', 'assignee', 'whatsappAccount', 'whatsappGroup'])
            ->when($r->filled('channel'), fn ($q) => $q->where('channel', $r->query('channel')))
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->query('status')))
            ->when($r->filled('priority'), fn ($q) => $q->where('priority', $r->query('priority')))
            ->when($r->filled('category'), fn ($q) => $q->where('category', $r->query('category')))
            ->when($r->filled('assignee'), fn ($q) => $q->where('assigned_user_id', $r->query('assignee')))
            ->when($r->filled('companyId'), fn ($q) => $q->where('company_id', $r->query('companyId')))
            ->when($r->boolean('unread'), fn ($q) => $q->where('unread_count', '>', 0))
            ->when(! $r->boolean('archived'), fn ($q) => $q->whereNull('archived_at'))
            ->when($r->filled('search'), fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('name', 'like', '%'.$r->query('search').'%')->orWhere('phone', 'like', '%'.$r->query('search').'%')));
        $this->scope($q, $r);

        return ['ok' => true, 'conversations' => $q->orderByDesc('is_pinned')->latest('last_message_at')->limit(500)->get()->map(fn ($c) => $this->row($c))];
    }

    public function messages(Request $r, Conversation $conversation, WhatsAppService $wa, NodeMediaService $nodeMedia)
    {
        $this->authorizeRow($r, $conversation);
        if (! $conversation->locked_by || $conversation->locked_by === $r->user()->id || $conversation->locked_at?->lt(now()->subMinutes(5))) {
            $conversation->update(['locked_by' => $r->user()->id, 'locked_at' => now(), 'unread_count' => 0]);
        }
        $window = $conversation->channel === 'whatsapp' ? $wa->replyWindow($conversation) : ['isOpen' => true, 'expiresAt' => null, 'lastCustomerMessageAt' => null];
        $provider = $conversation->whatsappAccount?->provider;

        return ['ok' => true,
            'messages' => $conversation->messages()->oldest()->limit(1000)->get()->map(function ($m) use ($nodeMedia) {
                $location = $m->media_type === 'location' ? $nodeMedia->locationFromPath($m->media_path) : null;
                $stored = $this->storedMedia($m);
                $nodeUrl = $stored && $stored['disk'] === 'local' ? $nodeMedia->signedUrl($stored['path']) : null;

                return ['id' => $m->id, 'direction' => $m->direction, 'senderType' => $m->sender_type, 'senderPhone' => $m->sender_phone, 'senderName' => $m->sender_name, 'body' => $m->body, 'mediaType' => $m->media_type, 'mediaMime' => $m->media_mime, 'mediaName' => $m->media_name, 'mediaSize' => $m->media_size, 'mediaPath' => $stored['path'] ?? $m->media_path, 'mediaUrl' => $stored && $m->media_type !== 'location' ? ($nodeUrl ?: ('/api/admin/messages/'.$m->id.'/media')) : null, 'location' => $location, 'deliveryStatus' => $m->delivery_status, 'createdAt' => $m->created_at?->toIso8601String()];
            }),
            'replyContext' => ['provider' => $provider, 'isWindowOpen' => $window['isOpen'], 'canSendFreeText' => true, 'requiresApprovedTemplate' => false, 'expiresAt' => $window['expiresAt']?->toIso8601String(), 'lastCustomerMessageAt' => $window['lastCustomerMessageAt']?->toIso8601String()],
        ];
    }

    public function update(Request $r, Conversation $conversation, AuditService $audit)
    {
        $this->authorizeRow($r, $conversation);
        $d = $r->validate(['status' => ['sometimes', Rule::in(['open', 'pending', 'waiting_agent', 'resolved', 'closed'])], 'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])], 'mode' => ['sometimes', Rule::in(['bot', 'human', 'waiting_agent'])], 'assignedUserId' => 'sometimes|nullable|uuid|exists:users,id', 'assignedEmployeeId' => 'sometimes|nullable|uuid|exists:users,id', 'department' => 'sometimes|string|max:80', 'category' => ['sometimes', Rule::in(['sales', 'service', 'complaint', 'follow_up', 'new_order'])], 'isPinned' => 'sometimes|boolean', 'archived' => 'sometimes|boolean']);
        $assigned = $d['assignedUserId'] ?? $d['assignedEmployeeId'] ?? null;
        $hasAssigned = array_key_exists('assignedUserId', $d) || array_key_exists('assignedEmployeeId', $d);
        if ($hasAssigned && $assigned) {
            $u = User::query()->where('status', 'active')->findOrFail($assigned);
            abort_unless($r->user()->canAccessCompany($u->company_id), 403, 'الموظف تابع لشركة أخرى');
        }
        $conversation->update(['status' => $d['status'] ?? $conversation->status, 'priority' => $d['priority'] ?? $conversation->priority, 'mode' => $d['mode'] ?? $conversation->mode, 'assigned_user_id' => $hasAssigned ? $assigned : $conversation->assigned_user_id, 'department' => $d['department'] ?? $conversation->department, 'category' => $d['category'] ?? $conversation->category, 'is_pinned' => $d['isPinned'] ?? $conversation->is_pinned, 'archived_at' => array_key_exists('archived', $d) ? ($d['archived'] ? now() : null) : $conversation->archived_at, 'resolved_at' => in_array($d['status'] ?? '', ['resolved', 'closed'], true) ? now() : $conversation->resolved_at]);
        $audit->record($r, 'conversation.updated', 'conversation', $conversation, $d);

        return ['ok' => true, 'conversation' => $this->row($conversation->fresh(['customer', 'assignee', 'whatsappAccount']))];
    }

    public function claim(Request $r, Conversation $conversation, ConversationAssignmentService $assignment, AuditService $audit)
    {
        $this->authorizeRow($r, $conversation);
        if ($conversation->locked_by && $conversation->locked_by !== $r->user()->id && $conversation->locked_at?->gt(now()->subMinutes(5))) {
            abort(409, 'المحادثة مفتوحة لدى موظف آخر');
        }
        $u = $r->boolean('automatic') ? $assignment->assign($conversation, $conversation->department) : $r->user();
        abort_unless($u, 409, 'لا يوجد موظف متاح ضمن السعة المحددة');
        $conversation->update(['assigned_user_id' => $u->id, 'locked_by' => $u->id, 'locked_at' => now(), 'mode' => 'human', 'unread_count' => 0]);
        $audit->record($r, 'conversation.claimed', 'conversation', $conversation, ['assignedUserId' => $u->id]);

        return ['ok' => true, 'conversation' => $this->row($conversation->fresh(['customer', 'assignee']))];
    }

    public function release(Request $r, Conversation $conversation, AuditService $audit)
    {
        $this->authorizeRow($r, $conversation);
        abort_unless(! $conversation->locked_by || $conversation->locked_by === $r->user()->id || in_array($r->user()->role, ['admin', 'manager'], true), 403);
        $conversation->update(['locked_by' => null, 'locked_at' => null]);
        $audit->record($r, 'conversation.released', 'conversation', $conversation);

        return ['ok' => true];
    }

    public function reply(Request $r, Conversation $conversation, WhatsAppService $wa, AuditService $audit)
    {
        $this->authorizeRow($r, $conversation);
        if ($conversation->locked_by && $conversation->locked_by !== $r->user()->id && $conversation->locked_at?->gt(now()->subMinutes(5))) {
            abort(409, 'المحادثة قيد الرد لدى موظف آخر');
        }
        $d = $r->validate(['message' => 'nullable|string|max:4096', 'body' => 'nullable|string|max:4096', 'attachment' => 'nullable|file|max:25600|mimetypes:image/jpeg,image/png,image/webp,audio/ogg,audio/mpeg,audio/mp4,audio/opus,video/mp4,application/pdf,application/octet-stream']);
        $body = trim((string) ($d['message'] ?? $d['body'] ?? ''));
        abort_if($body === '' && ! $r->hasFile('attachment'), 422, 'اكتب رسالة أو أرفق ملفًا');
        // Persist manual ownership before the send is queued so an inbound
        // webhook cannot trigger the assistant in parallel with the employee.
        $conversation->update(['mode' => 'human', 'assigned_user_id' => $conversation->assigned_user_id ?: $r->user()->id, 'locked_by' => $r->user()->id, 'locked_at' => now(), 'first_response_at' => $conversation->first_response_at ?: now(), 'last_message_at' => now(), 'last_human_reply_at' => now()]);
        if ($conversation->channel === 'whatsapp') {
            $recipient = $conversation->conversation_type === 'group' ? $conversation->whatsappGroup?->group_jid : $conversation->customer?->phone;
            abort_unless($recipient, 422, 'المحادثة غير مرتبطة بمستلم واتساب');
            $media = [];
            if ($file = $r->file('attachment')) {
                $type = $this->mediaType((string) $file->getMimeType(), (string) $file->getClientOriginalExtension());
                $path = $file->storeAs('whatsapp-media/'.$conversation->company_id.'/'.now()->format('Y/m'), Str::uuid().'.'.$file->extension(), 'local');
                abort_unless($path, 500, 'تعذر حفظ المرفق');
                $media = ['mediaType' => $type, 'mediaPath' => $path, 'mediaMime' => $file->getMimeType(), 'mediaName' => mb_substr($file->getClientOriginalName(), 0, 255)];
            }
            $o = $wa->queue(['to' => $recipient, 'body' => $body ?: null, 'purpose' => 'service', 'conversationId' => $conversation->id, 'whatsappAccountId' => $conversation->whatsapp_account_id, 'senderType' => 'agent', 'sentByName' => User::query()->find($conversation->assigned_user_id)?->name ?: $r->user()?->name, 'dedupeKey' => 'reply-'.$conversation->id.'-'.hash('sha256', $body.($media['mediaPath'] ?? '').microtime(true)), ...$media]);
            SendWhatsAppMessage::dispatchSync($o->id);
            $message = ['id' => $o->id, 'status' => 'queued'];
        } else {
            $m = Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'sender_type' => 'agent', 'body' => $body, 'delivery_status' => 'sent']);
            $message = ['id' => $m->id, 'status' => 'sent'];
        }
        $audit->record($r, 'conversation.replied', 'conversation', $conversation, ['assistantStopped' => true, 'sendMode' => 'manual']);

        return response()->json(['ok' => true, 'message' => $message, 'conversation' => $this->row($conversation->fresh(['customer', 'assignee', 'whatsappAccount', 'whatsappGroup']))], 201);
    }

    public function media(Request $r, Message $message)
    {
        $conversation = $message->conversation()->with(['customer', 'whatsappGroup'])->firstOrFail();
        $this->authorizeRow($r, $conversation);
        $stored = $message->media_type === 'location' ? null : $this->storedMedia($message);
        abort_unless($message->hasMedia() && $stored, 404, 'الوسائط غير موجودة');

        return response()->file(Storage::disk($stored['disk'])->path($stored['path']), ['Content-Type' => $message->media_mime ?: 'application/octet-stream', 'Content-Disposition' => 'inline; filename="'.str_replace(['"', "\r", "\n"], '', (string) ($message->media_name ?: basename($stored['path']))).'"', 'Cache-Control' => 'private, max-age=3600', 'Accept-Ranges' => 'bytes', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function mediaType(string $mime, string $extension): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') && strtolower($extension) === 'webp' => 'sticker',str_starts_with($mime, 'image/') => 'image',str_starts_with($mime, 'audio/') => 'audio',str_starts_with($mime, 'video/') => 'video',default => 'document'
        };
    }

    /** @return array{disk:string,path:string}|null */
    private function storedMedia(Message $message): ?array
    {
        if (! $message->hasMedia() || $message->media_type === 'location') {
            return null;
        }
        $original = ltrim(str_replace('\\', '/', (string) $message->media_path), '/');
        $paths = array_values(array_unique(array_filter([$original, preg_replace('#^(?:storage|public|private)/#', '', $original)])));
        foreach (['local' => storage_path('app/private'), 'public' => storage_path('app/public')] as $disk => $root) {
            foreach ($paths as $path) {
                if (! str_contains($path, '..') && file_exists($root.'/'.$path)) {
                    return ['disk' => $disk, 'path' => $path];
                }
            }
        }

        return null;
    }

    private function scope(Builder $q, Request $r): void
    {
        $u = $r->user();
        if (! $u->is_super_admin) {
            $q->where('company_id', $u->company_id);
        }if (! in_array($u->role, ['admin', 'manager', 'analyst'], true)) {
            $q->where(fn ($x) => $x->where('assigned_user_id', $u->id)->orWhere(fn ($y) => $y->whereNull('assigned_user_id')->where('department', $u->department)));
        }
    }

    private function authorizeRow(Request $r, Conversation $c): void
    {
        abort_unless($r->user()->canAccessCompany($c->company_id), 403, 'المحادثة تابعة لشركة أخرى');
        abort_unless($r->user()->canAccessAssigned($c->assigned_user_id, $c->department), 403, 'المحادثة خارج نطاقك');
        $c->loadMissing('customer');
    }

    private function row(Conversation $c): array
    {
        return ['id' => $c->id, 'companyId' => $c->company_id, 'customerId' => $c->customer_id, 'customerName' => $c->conversation_type === 'group' ? ($c->whatsappGroup?->name ?: 'قروب واتساب') : $c->customer?->name, 'customerPhone' => $c->conversation_type === 'group' ? $c->whatsappGroup?->group_jid : $c->customer?->phone, 'conversationType' => $c->conversation_type, 'whatsappGroupId' => $c->whatsapp_group_id, 'channel' => $c->channel, 'status' => $c->status, 'mode' => $c->mode, 'priority' => $c->priority, 'category' => $c->category, 'unreadCount' => $c->unread_count, 'isPinned' => $c->is_pinned, 'archivedAt' => $c->archived_at?->toIso8601String(), 'lockedBy' => $c->locked_by, 'department' => $c->department, 'assignedUserId' => $c->assigned_user_id, 'assignedEmployeeId' => $c->assigned_user_id, 'assignedUserName' => $c->assignee?->name, 'whatsappAccountId' => $c->whatsapp_account_id, 'whatsappAccountName' => $c->whatsappAccount?->name, 'whatsappProvider' => $c->whatsappAccount?->provider, 'lastMessageAt' => $c->last_message_at?->toIso8601String(), 'windowExpiresAt' => $c->whatsapp_window_expires_at?->toIso8601String()];
    }
}
