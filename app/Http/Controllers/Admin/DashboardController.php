<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\CsatResponse;
use App\Models\IntegrationConnection;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\IntegrationSettingsService;
use App\Services\SystemHealthService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        return ['ok' => true, 'metrics' => $this->metrics($request->user()), 'recentBookings' => Booking::query()->with('customer')->when(! $request->user()->hasPermission('bookings:read'), fn ($q) => $q->whereRaw('1 = 0'))->latest()->limit(8)->get()->map(fn ($b) => ['id' => $b->id, 'publicReference' => $b->public_reference, 'customerName' => $b->customer?->name, 'status' => $b->status, 'amountHalalas' => $b->amount_halalas, 'scheduledDate' => $b->scheduled_date?->format('Y-m-d')])];
    }

    public function kpis(Request $request)
    {
        return ['ok' => true, 'kpis' => $this->metrics($request->user())];
    }

    public function integrations(Request $request, SystemHealthService $health, IntegrationSettingsService $settings)
    {
        $wasender = WhatsappAccount::query()->where('provider', 'wasender')->orderByDesc('is_default')->orderByDesc('status')->first();

        $companyId = $request->user()->company_id;
        $payment = IntegrationConnection::query()->where('company_id', $companyId)->where('category', 'payment')->where('status', 'active')->first();
        $openai = $settings->openAi($companyId);

        return ['ok' => true, 'integrations' => [
            'wasender' => ['label' => 'WasenderAPI', 'configured' => filled($wasender?->api_key) || filled(config('services.wasender.api_key')), 'webhookSecretConfigured' => filled($wasender?->webhook_secret) || filled(config('services.wasender.webhook_secret')), 'description' => 'الإرسال والاستقبال عبر جلسة WasenderAPI'],
            'payment' => ['label' => 'بوابة الدفع', 'configured' => (bool) $payment, 'description' => $payment ? 'بوابة '.$payment->provider.' نشطة' : 'لا توجد بوابة نشطة'],
            'openai' => ['label' => 'OpenAI', 'configured' => filled($openai['key']), 'description' => 'المساعد الذكي مع قاعدة المعرفة المعتمدة'],
            'database' => ['label' => 'قاعدة البيانات', 'configured' => true, 'description' => 'MySQL وسجل التدقيق والصفوف التشغيلية'],
        ], 'webhooks' => ['wasender' => $wasender ? url('/api/whatsapp/wasender/webhook').'?account='.$wasender->id : url('/api/whatsapp/wasender/webhook'), 'payment' => url('/api/payments/webhook')], 'health' => $health->snapshot()];
    }

    private function metrics(User $user): array
    {
        $paid = Payment::query()->where('status', 'paid')->sum('amount_halalas');
        $csat = CsatResponse::query()->avg('score');

        $all = ['bookings' => Booking::query()->count(), 'awaitingPayment' => Booking::query()->where('status', 'awaiting_payment')->count(), 'paidBookings' => Booking::query()->whereIn('status', ['paid', 'scheduled', 'completed'])->count(), 'completedBookings' => Booking::query()->where('status', 'completed')->count(), 'revenueHalalas' => (int) $paid, 'openConversations' => Conversation::query()->whereNotIn('status', ['resolved', 'closed'])->count(), 'waitingAgent' => Conversation::query()->where('status', 'waiting_agent')->count(), 'openTickets' => Ticket::query()->whereNotIn('status', ['resolved', 'closed'])->count(), 'salesLeads' => Lead::query()->count(), 'wonLeads' => Lead::query()->where('stage', 'won')->count(), 'csatAverage' => round((float) $csat, 2)];
        $allowed = match ($user->role) {
            'customer_service' => ['bookings', 'awaitingPayment', 'openConversations', 'waitingAgent', 'openTickets', 'csatAverage'],
            'sales' => ['bookings', 'paidBookings', 'revenueHalalas', 'salesLeads', 'wonLeads'],
            'operations' => ['bookings', 'awaitingPayment', 'paidBookings', 'completedBookings'],
            'marketing' => ['bookings', 'paidBookings', 'salesLeads', 'wonLeads'],
            default => array_keys($all),
        };

        return array_intersect_key($all, array_flip($allowed));
    }
}
