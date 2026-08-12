<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\AutomationFlow;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\CsatResponse;
use App\Models\Customer;
use App\Models\Department;
use App\Models\IntegrationConnection;
use App\Models\Lead;
use App\Models\ManagedFile;
use App\Models\OperationalAlert;
use App\Models\OutboxMessage;
use App\Models\SalesInvoice;
use App\Models\SalesOpportunity;
use App\Models\SalesOrder;
use App\Models\SalesQuote;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WhatsappTemplate;
use Carbon\CarbonImmutable;

class ReportService
{
    public function build(User $user, string $section, string $range): array
    {
        abort_unless(in_array($section, $user->allowedReportSections(), true) || ($section !== 'all' && in_array('all', $user->allowedReportSections(), true)), 403, 'لا تملك صلاحية تقرير هذا القسم');
        $days = match ($range) {
            '7d' => 7, '90d' => 90, '365d' => 365, 'all' => 36500, default => 30
        };
        $since = CarbonImmutable::now()->subDays($days);

        return match ($section) {
            'bookings' => $this->bookings($since, $user),
            'customers' => $this->customers($since, $user),
            'whatsapp' => $this->whatsapp($since, $user),
            'support' => $this->support($since, $user),
            'sales' => $this->sales($since, $user),
            'marketing' => $this->marketing($since, $user),
            'companies' => $this->companies($user),
            'employees' => $this->employees($since, $user),
            'branches' => $this->branches($user),
            'departments' => $this->departments($user),
            'files' => $this->files($since, $user),
            'templates' => $this->modelRows(WhatsappTemplate::query()->where('created_at', '>=', $since), [['display_name', 'القالب'], ['meta_name', 'اسم Meta'], ['language', 'اللغة'], ['category', 'التصنيف'], ['status', 'الحالة']]),
            'automation' => $this->modelRows(AutomationFlow::query()->where('created_at', '>=', $since), [['name', 'المسار'], ['trigger_type', 'المشغل'], ['status', 'الحالة'], ['runs_count', 'التشغيل'], ['failures_count', 'الأخطاء']]),
            'campaigns' => $this->modelRows(Campaign::query()->where('created_at', '>=', $since), [['name', 'الحملة'], ['status', 'الحالة'], ['total_recipients', 'الجمهور'], ['sent_count', 'أرسل'], ['delivered_count', 'وصل'], ['read_count', 'قرأ'], ['reply_count', 'رد'], ['failed_count', 'فشل']]),
            'alerts' => $this->modelRows(OperationalAlert::query()->where('created_at', '>=', $since), [['severity', 'الخطورة'], ['title', 'التنبيه'], ['message', 'التفاصيل'], ['created_at', 'التاريخ'], ['resolved_at', 'المعالجة']]),
            'audit' => $this->modelRows(AuditLog::query()->where('created_at', '>=', $since), [['action', 'الإجراء'], ['actor_email', 'المستخدم'], ['entity_type', 'نوع السجل'], ['entity_id', 'معرف السجل'], ['ip_address', 'IP'], ['created_at', 'التاريخ']]),
            'opportunities' => $this->modelRows(SalesOpportunity::query()->where('created_at', '>=', $since), [['reference', 'المرجع'], ['title', 'الفرصة'], ['stage', 'المرحلة'], ['expected_value_halalas', 'القيمة'], ['probability', 'الاحتمال'], ['source', 'المصدر'], ['utm_campaign', 'الحملة'], ['created_at', 'التاريخ']]),
            'quotes' => $this->modelRows(SalesQuote::query()->where('created_at', '>=', $since), [['reference', 'المرجع'], ['status', 'الحالة'], ['subtotal_halalas', 'قبل الضريبة'], ['discount_halalas', 'الخصم'], ['tax_halalas', 'الضريبة'], ['total_halalas', 'الإجمالي'], ['created_at', 'التاريخ']]),
            'orders' => $this->modelRows(SalesOrder::query()->where('created_at', '>=', $since), [['reference', 'المرجع'], ['status', 'الحالة'], ['service_type', 'الخدمة'], ['total_halalas', 'الإجمالي'], ['paid_halalas', 'المدفوع'], ['due_at', 'الاستحقاق']]),
            'invoices' => $this->modelRows(SalesInvoice::query()->where('created_at', '>=', $since), [['reference', 'الفاتورة'], ['status', 'الحالة'], ['amount_halalas', 'المبلغ'], ['payment_provider', 'بوابة الدفع'], ['due_at', 'الاستحقاق'], ['paid_at', 'التحصيل']]),
            'approvals' => $this->modelRows(ApprovalRequest::query()->where('created_at', '>=', $since), [['type', 'النوع'], ['subject_type', 'السجل'], ['status', 'الحالة'], ['reason', 'السبب'], ['decided_at', 'تاريخ القرار']]),
            'integrations' => $this->modelRows(IntegrationConnection::query()->where('created_at', '>=', $since), [['name', 'الاتصال'], ['provider', 'المزود'], ['category', 'التصنيف'], ['status', 'الحالة'], ['last_test_status', 'نتيجة الاختبار'], ['last_tested_at', 'آخر اختبار']]),
            default => $this->executive($since, $user),
        } + ['ok' => true, 'section' => $section, 'range' => $range, 'generatedAt' => now()->toIso8601String()];
    }

    private function modelRows($query, array $columns): array
    {
        $models = $query->latest()->limit(5000)->get();

        return ['summary' => ['records' => $models->count()], 'columns' => collect($columns)->map(fn ($c) => ['key' => $c[0], 'label' => $c[1]])->all(), 'rows' => $models->map(function ($model) use ($columns) {
            $row = [];
            foreach ($columns as $column) {
                $value = $model->{$column[0]};
                $row[$column[0]] = $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
            }

            return $row;
        })->all()];
    }

    private function bookings(CarbonImmutable $since, User $user): array
    {
        $rows = Booking::query()->with('customer')->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('customer', fn ($x) => $x->where('company_id', $user->company_id)))
            ->latest()->limit(2000)->get();

        return ['summary' => ['bookings' => $rows->count(), 'completed' => $rows->where('status', 'completed')->count(), 'revenueHalalas' => $rows->whereIn('status', ['paid', 'scheduled', 'completed'])->sum('amount_halalas')],
            'columns' => [['key' => 'reference', 'label' => 'المرجع'], ['key' => 'customer', 'label' => 'العميل'], ['key' => 'beneficiary', 'label' => 'المتوكل عنه'], ['key' => 'date', 'label' => 'الموعد'], ['key' => 'status', 'label' => 'الحالة'], ['key' => 'amount', 'label' => 'القيمة']],
            'rows' => $rows->map(fn ($b) => ['reference' => $b->public_reference, 'customer' => $b->customer?->name, 'beneficiary' => $b->beneficiary_name, 'date' => $b->scheduled_date?->format('Y-m-d'), 'status' => $b->status, 'amount' => $b->amount_halalas])->all()];
    }

    private function customers(CarbonImmutable $since, User $user): array
    {
        $rows = Customer::query()->where('created_at', '>=', $since)->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->latest()->limit(2000)->get();

        return ['summary' => ['customers' => $rows->count(), 'marketingConsent' => $rows->where('marketing_consent', true)->count()], 'columns' => [['key' => 'name', 'label' => 'الاسم'], ['key' => 'phone', 'label' => 'الجوال'], ['key' => 'email', 'label' => 'البريد'], ['key' => 'source', 'label' => 'المصدر'], ['key' => 'createdAt', 'label' => 'تاريخ الإضافة']], 'rows' => $rows->map(fn ($c) => ['name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'source' => $c->source, 'createdAt' => $c->created_at?->toIso8601String()])->all()];
    }

    private function whatsapp(CarbonImmutable $since, User $user): array
    {
        $rows = Conversation::query()->with(['customer', 'whatsappAccount'])->where('created_at', '>=', $since)->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->latest()->limit(2000)->get();

        return ['summary' => ['conversations' => $rows->count(), 'open' => $rows->where('status', 'open')->count(), 'humanMode' => $rows->where('mode', 'human')->count()], 'columns' => [['key' => 'customer', 'label' => 'العميل'], ['key' => 'channel', 'label' => 'القناة'], ['key' => 'number', 'label' => 'رقم واتساب'], ['key' => 'mode', 'label' => 'الوضع'], ['key' => 'status', 'label' => 'الحالة'], ['key' => 'lastMessageAt', 'label' => 'آخر رسالة']], 'rows' => $rows->map(fn ($c) => ['customer' => $c->customer?->name, 'channel' => $c->channel, 'number' => $c->whatsappAccount?->phone_number, 'mode' => $c->mode, 'status' => $c->status, 'lastMessageAt' => $c->last_message_at?->toIso8601String()])->all()];
    }

    private function companies(User $user): array
    {
        $rows = Company::query()->withCount(['employees', 'branches', 'departments', 'whatsappAccounts'])->when(! $user->is_super_admin, fn ($q) => $q->whereKey($user->company_id))->orderBy('name')->get();

        return ['summary' => ['companies' => $rows->count(), 'active' => $rows->where('status', 'active')->count()], 'columns' => [['key' => 'name', 'label' => 'الشركة'], ['key' => 'code', 'label' => 'الرمز'], ['key' => 'employees', 'label' => 'الموظفون'], ['key' => 'branches', 'label' => 'الفروع'], ['key' => 'departments', 'label' => 'الأقسام'], ['key' => 'whatsapp', 'label' => 'قنوات واتساب'], ['key' => 'status', 'label' => 'الحالة']], 'rows' => $rows->map(fn ($c) => ['name' => $c->name, 'code' => $c->code, 'employees' => $c->employees_count, 'branches' => $c->branches_count, 'departments' => $c->departments_count, 'whatsapp' => $c->whatsapp_accounts_count, 'status' => $c->status])->all()];
    }

    private function employees(CarbonImmutable $since, User $user): array
    {
        $rows = User::query()->with(['company', 'branch', 'departmentRecord'])->where('created_at', '>=', $since)->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->orderBy('name')->get();

        return ['summary' => ['employees' => $rows->count(), 'active' => $rows->where('status', 'active')->count()], 'columns' => [['key' => 'name', 'label' => 'الموظف'], ['key' => 'company', 'label' => 'الشركة'], ['key' => 'branch', 'label' => 'الفرع'], ['key' => 'department', 'label' => 'القسم'], ['key' => 'role', 'label' => 'الدور'], ['key' => 'status', 'label' => 'الحالة']], 'rows' => $rows->map(fn ($u) => ['name' => $u->name, 'company' => $u->company?->name, 'branch' => $u->branch?->name, 'department' => $u->departmentRecord?->name ?: $u->department, 'role' => $u->role, 'status' => $u->status])->all()];
    }

    private function branches(User $user): array
    {
        $rows = Branch::query()->with('company')->withCount(['employees', 'departments'])->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->orderBy('name')->get();

        return ['summary' => ['branches' => $rows->count(), 'active' => $rows->where('status', 'active')->count()], 'columns' => [['key' => 'name', 'label' => 'الفرع'], ['key' => 'company', 'label' => 'الشركة'], ['key' => 'city', 'label' => 'المدينة'], ['key' => 'employees', 'label' => 'الموظفون'], ['key' => 'departments', 'label' => 'الأقسام'], ['key' => 'status', 'label' => 'الحالة']], 'rows' => $rows->map(fn ($b) => ['name' => $b->name, 'company' => $b->company?->name, 'city' => $b->city, 'employees' => $b->employees_count, 'departments' => $b->departments_count, 'status' => $b->status])->all()];
    }

    private function departments(User $user): array
    {
        $rows = Department::query()->with(['company', 'branch'])->withCount('employees')->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->orderBy('name')->get();

        return ['summary' => ['departments' => $rows->count(), 'active' => $rows->where('status', 'active')->count()], 'columns' => [['key' => 'name', 'label' => 'القسم'], ['key' => 'company', 'label' => 'الشركة'], ['key' => 'branch', 'label' => 'الفرع'], ['key' => 'employees', 'label' => 'الموظفون'], ['key' => 'status', 'label' => 'الحالة']], 'rows' => $rows->map(fn ($d) => ['name' => $d->name, 'company' => $d->company?->name, 'branch' => $d->branch?->name, 'employees' => $d->employees_count, 'status' => $d->status])->all()];
    }

    private function files(CarbonImmutable $since, User $user): array
    {
        $rows = ManagedFile::query()->with(['company', 'branch', 'department', 'uploader'])->where('created_at', '>=', $since)->when(! $user->is_super_admin, fn ($q) => $q->where('company_id', $user->company_id))->latest()->limit(2000)->get();

        return ['summary' => ['files' => $rows->count(), 'sizeBytes' => $rows->sum('size_bytes')], 'columns' => [['key' => 'title', 'label' => 'العنوان'], ['key' => 'file', 'label' => 'اسم الملف'], ['key' => 'type', 'label' => 'النوع'], ['key' => 'size', 'label' => 'الحجم بالبايت'], ['key' => 'branch', 'label' => 'الفرع'], ['key' => 'department', 'label' => 'القسم'], ['key' => 'uploader', 'label' => 'رفع بواسطة']], 'rows' => $rows->map(fn ($f) => ['title' => $f->title, 'file' => $f->original_name, 'type' => $f->mime_type, 'size' => $f->size_bytes, 'branch' => $f->branch?->name, 'department' => $f->department?->name, 'uploader' => $f->uploader?->name])->all()];
    }

    private function executive(CarbonImmutable $since, User $user): array
    {
        $bookings = Booking::query()->with('customer')->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('customer', fn ($x) => $x->where('company_id', $user->company_id)))
            ->latest()->limit(500)->get();

        return ['summary' => [
            'bookings' => $bookings->count(), 'paidBookings' => $bookings->whereIn('status', ['paid', 'scheduled', 'completed'])->count(), 'completedBookings' => $bookings->where('status', 'completed')->count(), 'revenueHalalas' => $bookings->whereIn('status', ['paid', 'scheduled', 'completed'])->sum('amount_halalas'),
        ], 'columns' => [['key' => 'publicReference', 'label' => 'المرجع'], ['key' => 'customerName', 'label' => 'العميل'], ['key' => 'scheduledDate', 'label' => 'الموعد'], ['key' => 'status', 'label' => 'الحالة'], ['key' => 'amountHalalas', 'label' => 'القيمة']],
            'rows' => $bookings->map(fn ($b) => ['id' => $b->id, 'publicReference' => $b->public_reference, 'customerName' => $b->customer?->name, 'scheduledDate' => $b->scheduled_date?->format('Y-m-d'), 'status' => $b->status, 'amountHalalas' => $b->amount_halalas])->all()];
    }

    private function support(CarbonImmutable $since, User $user): array
    {
        $tickets = Ticket::query()->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('customer', fn ($x) => $x->where('company_id', $user->company_id)))
            ->when(! in_array($user->role, ['admin', 'manager', 'analyst'], true), fn ($q) => $q->where(fn ($x) => $x->where('assigned_user_id', $user->id)->orWhereNull('assigned_user_id')))
            ->latest()->limit(500)->get();
        $csat = CsatResponse::query()->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('customer', fn ($x) => $x->where('company_id', $user->company_id)))->get();

        return ['summary' => ['tickets' => $tickets->count(), 'openTickets' => $tickets->whereNotIn('status', ['resolved', 'closed'])->count(), 'resolvedTickets' => $tickets->whereIn('status', ['resolved', 'closed'])->count(), 'csatAverage' => round((float) $csat->avg('score'), 2)],
            'columns' => [['key' => 'reference', 'label' => 'المرجع'], ['key' => 'subject', 'label' => 'الموضوع'], ['key' => 'category', 'label' => 'التصنيف'], ['key' => 'priority', 'label' => 'الأولوية'], ['key' => 'status', 'label' => 'الحالة']],
            'rows' => $tickets->map(fn ($t) => ['id' => $t->id, 'reference' => $t->reference, 'subject' => $t->subject, 'category' => $t->category, 'priority' => $t->priority, 'status' => $t->status])->all()];
    }

    private function sales(CarbonImmutable $since, User $user): array
    {
        $leads = Lead::query()->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('customer', fn ($x) => $x->where('company_id', $user->company_id)))
            ->when(! in_array($user->role, ['admin', 'manager', 'analyst'], true), fn ($q) => $q->where(fn ($x) => $x->where('owner_user_id', $user->id)->orWhereNull('owner_user_id')))
            ->latest()->limit(500)->get();

        return ['summary' => ['leads' => $leads->count(), 'wonLeads' => $leads->where('stage', 'won')->count(), 'pipelineHalalas' => $leads->whereNotIn('stage', ['won', 'lost'])->sum('expected_value_halalas'), 'wonValueHalalas' => $leads->where('stage', 'won')->sum('expected_value_halalas')],
            'columns' => [['key' => 'title', 'label' => 'الفرصة'], ['key' => 'source', 'label' => 'المصدر'], ['key' => 'stage', 'label' => 'المرحلة'], ['key' => 'expectedValueHalalas', 'label' => 'القيمة'], ['key' => 'nextAction', 'label' => 'الإجراء التالي']],
            'rows' => $leads->map(fn ($l) => ['id' => $l->id, 'title' => $l->title, 'source' => $l->source, 'stage' => $l->stage, 'expectedValueHalalas' => $l->expected_value_halalas, 'nextAction' => $l->next_action])->all()];
    }

    private function marketing(CarbonImmutable $since, User $user): array
    {
        $messages = OutboxMessage::query()->where('purpose', 'marketing')->where('created_at', '>=', $since)
            ->when(! $user->is_super_admin, fn ($q) => $q->whereHas('whatsappAccount', fn ($x) => $x->where('company_id', $user->company_id)))
            ->latest()->limit(500)->get();

        return ['summary' => ['queuedMessages' => $messages->count(), 'sentMessages' => $messages->whereIn('status', ['sent', 'delivered', 'read'])->count(), 'failedMessages' => $messages->where('status', 'failed')->count(), 'campaigns' => $messages->pluck('campaign_name')->filter()->unique()->count()],
            'columns' => [['key' => 'campaignName', 'label' => 'الحملة'], ['key' => 'recipient', 'label' => 'المستلم'], ['key' => 'templateName', 'label' => 'القالب'], ['key' => 'status', 'label' => 'الحالة'], ['key' => 'createdAt', 'label' => 'التاريخ']],
            'rows' => $messages->map(fn ($m) => ['id' => $m->id, 'campaignName' => $m->campaign_name, 'recipient' => $m->recipient, 'templateName' => $m->template_name, 'status' => $m->status, 'createdAt' => $m->created_at?->toIso8601String()])->all()];
    }
}
