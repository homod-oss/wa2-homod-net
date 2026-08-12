<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\IntegrationConnection;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesOpportunity;
use App\Models\SalesOrder;
use App\Models\SalesQuote;
use App\Services\AuditService;
use App\Services\IntegrationSettingsService;
use App\Services\MyFatoorahService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SalesSuiteController extends Controller
{
    public function overview(Request $request)
    {
        $companyId = $this->company($request);
        $opportunities = SalesOpportunity::query()->where('company_id', $companyId)->with(['customer:id,name,phone', 'owner:id,name'])->latest()->limit(500)->get();
        $quotes = SalesQuote::query()->where('company_id', $companyId)->with(['items', 'customer:id,name'])->latest()->limit(500)->get();
        $orders = SalesOrder::query()->where('company_id', $companyId)->with(['invoice', 'customer:id,name'])->latest()->limit(500)->get();
        $invoices = SalesInvoice::query()->where('company_id', $companyId)->latest()->limit(500)->get();
        $integrations = IntegrationConnection::query()->where('company_id', $companyId)->latest()->get()->makeHidden(['encrypted_config', 'webhook_secret_ref']);
        $approvals = ApprovalRequest::query()->where('company_id', $companyId)->latest()->limit(500)->get();
        $won = $opportunities->where('stage', 'won');
        $paid = $invoices->where('status', 'paid');
        $campaignSpend = (int) DB::table('campaigns')->where('company_id', $companyId)->sum('spend_halalas');

        return ['ok' => true,
            'opportunities' => $opportunities, 'quotes' => $quotes, 'orders' => $orders, 'invoices' => $invoices,
            'integrations' => $integrations, 'approvals' => $approvals,
            'customers' => Customer::query()->where('company_id', $companyId)->latest()->limit(1000)->get(['id', 'name', 'phone', 'source', 'utm_campaign']),
            'products' => Product::query()->where('company_id', $companyId)->orderBy('name')->get(),
            'summary' => [
                'pipelineValueHalalas' => $opportunities->whereNotIn('stage', ['won', 'lost'])->sum('expected_value_halalas'),
                'wonValueHalalas' => $won->sum('expected_value_halalas'),
                'collectedHalalas' => $paid->sum('amount_halalas'),
                'outstandingHalalas' => $invoices->whereNotIn('status', ['paid', 'cancelled'])->sum('amount_halalas'),
                'conversionRate' => $opportunities->count() ? round($won->count() * 100 / $opportunities->count(), 1) : 0,
                'pendingApprovals' => $approvals->where('status', 'pending')->count(),
                'activeIntegrations' => $integrations->where('status', 'active')->count(),
                'campaignSpendHalalas' => $campaignSpend,
                'customerAcquisitionCostHalalas' => $won->count() ? intdiv($campaignSpend, max(1, $won->count())) : 0,
            ],
        ];
    }

    public function storeOpportunity(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'customerId' => 'required|uuid|exists:customers,id', 'conversationId' => 'nullable|uuid|exists:conversations,id', 'title' => 'required|string|max:180',
            'expectedValueHalalas' => 'integer|min:0', 'source' => 'nullable|string|max:80', 'utmCampaign' => 'nullable|string|max:255', 'nextFollowUpAt' => 'nullable|date',
        ]);
        $companyId = $this->company($request);
        $customer = Customer::query()->withoutGlobalScopes()->findOrFail($data['customerId']);
        abort_unless($customer->company_id === $companyId, 422, 'العميل تابع لشركة أخرى');
        if (isset($data['conversationId'])) {
            abort_unless(DB::table('conversations')->where('id', $data['conversationId'])->where('company_id', $companyId)->exists(), 422, 'المحادثة تابعة لشركة أخرى');
        }
        $model = SalesOpportunity::query()->create([
            'company_id' => $companyId, 'customer_id' => $customer->id, 'conversation_id' => $data['conversationId'] ?? null, 'owner_id' => $request->user()->id,
            'reference' => $this->reference('OPP'), 'title' => $data['title'], 'stage' => 'new', 'expected_value_halalas' => $data['expectedValueHalalas'] ?? 0,
            'probability' => 10, 'currency' => 'SAR', 'source' => $data['source'] ?? $customer->source, 'utm_campaign' => $data['utmCampaign'] ?? $customer->utm_campaign,
            'next_follow_up_at' => $data['nextFollowUpAt'] ?? null,
        ]);
        if ($model->next_follow_up_at) {
            DB::table('sales_follow_ups')->insert(['id' => (string) Str::uuid(), 'company_id' => $companyId, 'opportunity_id' => $model->id, 'type' => 'whatsapp', 'message' => 'مرحبًا، نتابع معكم الطلب السابق ويسعدنا إكمال الخدمة عند رغبتكم.', 'scheduled_at' => $model->next_follow_up_at, 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        }
        $audit->record($request, 'sales_opportunity.created', 'sales_opportunity', $model);

        return response()->json(['ok' => true, 'opportunity' => $model->load('customer:id,name,phone')], 201);
    }

    public function updateOpportunity(Request $request, SalesOpportunity $opportunity, AuditService $audit)
    {
        $this->authorizeCompany($request, $opportunity->company_id);
        $data = $request->validate([
            'stage' => ['sometimes', Rule::in(['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])], 'probability' => 'sometimes|integer|min:0|max:100',
            'expectedValueHalalas' => 'sometimes|integer|min:0', 'nextFollowUpAt' => 'nullable|date', 'lossReason' => 'nullable|string|max:255',
        ]);
        $stage = $data['stage'] ?? $opportunity->stage;
        abort_if($stage === 'lost' && blank($data['lossReason'] ?? $opportunity->loss_reason), 422, 'سبب خسارة الفرصة مطلوب');
        $opportunity->update([
            'stage' => $stage, 'probability' => $data['probability'] ?? $opportunity->probability,
            'expected_value_halalas' => $data['expectedValueHalalas'] ?? $opportunity->expected_value_halalas,
            'next_follow_up_at' => array_key_exists('nextFollowUpAt', $data) ? $data['nextFollowUpAt'] : $opportunity->next_follow_up_at,
            'loss_reason' => $data['lossReason'] ?? $opportunity->loss_reason,
            'won_at' => $stage === 'won' ? ($opportunity->won_at ?: now()) : null, 'lost_at' => $stage === 'lost' ? ($opportunity->lost_at ?: now()) : null,
        ]);
        if (array_key_exists('nextFollowUpAt', $data) && $data['nextFollowUpAt']) {
            DB::table('sales_follow_ups')->where('opportunity_id', $opportunity->id)->where('status', 'scheduled')->delete();
            DB::table('sales_follow_ups')->insert(['id' => (string) Str::uuid(), 'company_id' => $opportunity->company_id, 'opportunity_id' => $opportunity->id, 'type' => 'whatsapp', 'message' => 'مرحبًا، نتابع معكم الطلب السابق ويسعدنا إكمال الخدمة عند رغبتكم.', 'scheduled_at' => $data['nextFollowUpAt'], 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        }
        $audit->record($request, 'sales_opportunity.updated', 'sales_opportunity', $opportunity, $data);

        return ['ok' => true, 'opportunity' => $opportunity];
    }

    public function analyzeOpportunity(Request $request, SalesOpportunity $opportunity, AuditService $audit, IntegrationSettingsService $integrations)
    {
        $this->authorizeCompany($request, $opportunity->company_id);
        $messages = $opportunity->conversation_id ? DB::table('messages')->where('conversation_id', $opportunity->conversation_id)->latest('created_at')->limit(20)->get()->reverse()->pluck('body')->implode("\n") : '';
        $insights = ['intent' => 'غير محدد', 'sentiment' => 'محايد', 'risk' => 'متوسط', 'nextBestAction' => 'الاتصال بالعميل وتأكيد الاحتياج والميزانية', 'generatedAt' => now()->toIso8601String(), 'source' => 'rules'];
        if (Str::contains($messages, ['سعر', 'تكلفة', 'دفع', 'رابط'])) {
            $insights['intent'] = 'شراء';
            $insights['nextBestAction'] = 'إرسال عرض سعر صالح ورابط دفع';
            $insights['risk'] = 'منخفض';
        }
        if (Str::contains($messages, ['غالي', 'رفض', 'إلغاء', 'مشكلة'])) {
            $insights['sentiment'] = 'يحتاج متابعة';
            $insights['risk'] = 'مرتفع';
            $insights['nextBestAction'] = 'مراجعة الاعتراض وتحويل الخصم للموافقة عند الحاجة';
        }
        $openai = $integrations->openAi($opportunity->company_id);
        if (filled($openai['key']) && $messages !== '') {
            try {
                $response = Http::timeout(20)->withToken($openai['key'])->post(rtrim($openai['base_url'], '/').'/responses', [
                    'model' => $openai['model'], 'store' => false, 'max_output_tokens' => 300,
                    'instructions' => 'حلل محادثة مبيعات عربية. أعد JSON فقط بالمفاتيح intent,sentiment,risk,nextBestAction دون بيانات حساسة أو وعود غير مؤكدة.',
                    'input' => mb_substr($messages, 0, 8000),
                ])->throw()->json();
                $text = collect($response['output'] ?? [])->flatMap(fn ($o) => $o['content'] ?? [])->firstWhere('type', 'output_text')['text'] ?? '';
                $decoded = json_decode(trim(str_replace(['```json', '```'], '', $text)), true);
                if (is_array($decoded)) {
                    $insights = array_merge($insights, array_intersect_key($decoded, array_flip(['intent', 'sentiment', 'risk', 'nextBestAction'])), ['source' => 'openai']);
                }
            } catch (\Throwable) {
            }
        }
        $opportunity->update(['ai_insights' => $insights]);
        $audit->record($request, 'sales_opportunity.analyzed', 'sales_opportunity', $opportunity);

        return ['ok' => true, 'insights' => $insights];
    }

    public function storeQuote(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'opportunityId' => 'required|uuid|exists:sales_opportunities,id', 'discountHalalas' => 'integer|min:0', 'validUntil' => 'nullable|date|after:today', 'terms' => 'nullable|string|max:4000',
            'items' => 'required|array|min:1|max:100', 'items.*.productId' => 'nullable|uuid|exists:products,id', 'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|max:999999', 'items.*.unitPriceHalalas' => 'required|integer|min:0', 'items.*.taxRate' => 'numeric|min:0|max:100',
        ]);
        $companyId = $this->company($request);
        $opportunity = SalesOpportunity::query()->withoutGlobalScopes()->findOrFail($data['opportunityId']);
        abort_unless($opportunity->company_id === $companyId, 422, 'الفرصة تابعة لشركة أخرى');

        return DB::transaction(function () use ($request, $audit, $data, $companyId, $opportunity) {
            $subtotal = collect($data['items'])->sum(fn ($i) => (int) round($i['quantity'] * $i['unitPriceHalalas']));
            $discount = min($data['discountHalalas'] ?? 0, $subtotal);
            $taxable = max(0, $subtotal - $discount);
            $weightedTax = $subtotal ? collect($data['items'])->sum(fn ($i) => round($i['quantity'] * $i['unitPriceHalalas'] * ($i['taxRate'] ?? 15) / 100)) : 0;
            $tax = (int) round($weightedTax * ($taxable / max(1, $subtotal)));
            $threshold = (int) config('app.quote_discount_approval_halalas', 50000);
            $status = $discount > $threshold ? 'pending_approval' : 'approved';
            $quote = SalesQuote::query()->create(['company_id' => $companyId, 'opportunity_id' => $opportunity->id, 'customer_id' => $opportunity->customer_id, 'created_by' => $request->user()->id, 'reference' => $this->reference('QUO'), 'status' => $status, 'subtotal_halalas' => $subtotal, 'discount_halalas' => $discount, 'tax_halalas' => $tax, 'total_halalas' => $taxable + $tax, 'currency' => 'SAR', 'valid_until' => $data['validUntil'] ?? now()->addDays(7), 'terms' => $data['terms'] ?? null, 'approved_at' => $status === 'approved' ? now() : null, 'approved_by' => $status === 'approved' ? $request->user()->id : null]);
            foreach ($data['items'] as $item) {
                $quote->items()->create(['product_id' => $item['productId'] ?? null, 'description' => $item['description'], 'quantity' => $item['quantity'], 'unit_price_halalas' => $item['unitPriceHalalas'], 'tax_rate' => $item['taxRate'] ?? 15, 'line_total_halalas' => (int) round($item['quantity'] * $item['unitPriceHalalas'])]);
            }
            if ($status === 'pending_approval') {
                ApprovalRequest::query()->create(['company_id' => $companyId, 'type' => 'discount', 'subject_type' => 'sales_quote', 'subject_id' => $quote->id, 'status' => 'pending', 'payload' => ['discountHalalas' => $discount, 'totalHalalas' => $quote->total_halalas], 'requested_by' => $request->user()->id]);
            }
            $opportunity->update(['stage' => 'proposal', 'probability' => 50, 'expected_value_halalas' => $quote->total_halalas]);
            $audit->record($request, 'sales_quote.created', 'sales_quote', $quote);

            return response()->json(['ok' => true, 'quote' => $quote->load('items')], 201);
        });
    }

    public function convertQuote(Request $request, SalesQuote $quote, AuditService $audit)
    {
        $this->authorizeCompany($request, $quote->company_id);
        abort_unless(in_array($quote->status, ['approved', 'sent', 'accepted'], true), 409, 'العرض غير معتمد');
        $order = DB::transaction(function () use ($request, $quote, $audit) {
            $order = SalesOrder::query()->firstOrCreate(['sales_quote_id' => $quote->id], ['company_id' => $quote->company_id, 'opportunity_id' => $quote->opportunity_id, 'customer_id' => $quote->customer_id, 'reference' => $this->reference('ORD'), 'status' => 'pending_payment', 'total_halalas' => $quote->total_halalas, 'currency' => $quote->currency, 'service_type' => $request->input('serviceType'), 'due_at' => $request->input('dueAt', now()->addDays(3))]);
            $order->invoice()->firstOrCreate([], ['company_id' => $quote->company_id, 'reference' => $this->reference('INV'), 'status' => 'unpaid', 'amount_halalas' => $quote->total_halalas, 'currency' => $quote->currency, 'due_at' => $order->due_at]);
            $quote->update(['status' => 'accepted']);
            $quote->opportunity()->update(['stage' => 'negotiation', 'probability' => 75]);
            $audit->record($request, 'sales_quote.converted', 'sales_order', $order);

            return $order;
        });

        return ['ok' => true, 'order' => $order->load('invoice')];
    }

    public function paymentLink(Request $request, SalesInvoice $invoice, AuditService $audit, MyFatoorahService $myFatoorah)
    {
        $this->authorizeCompany($request, $invoice->company_id);
        abort_if(in_array($invoice->status, ['paid', 'cancelled'], true), 409, 'الفاتورة لا تقبل دفعًا جديدًا');
        $connection = IntegrationConnection::query()->where('company_id', $invoice->company_id)->where('category', 'payment')->where('status', 'active')->first();
        abort_unless($connection, 422, 'لا توجد بوابة دفع نشطة لهذه الشركة');
        $url = null;
        $provider = $connection->provider;
        if ($connection) {
            $config = $connection->encrypted_config ?? [];
            try {
                if ($connection->provider === 'myfatoorah') {
                    $result = $myFatoorah->createPayment($connection, $invoice);
                    $url = $result['url'];
                    $invoice->provider_payment_id = $result['invoice_id'];
                } elseif (filled($config['api_url'] ?? null)) {
                    $body = Http::timeout(20)->withToken($config['secret_key'] ?? '')->post(rtrim($config['api_url'], '/').'/payments', ['amount' => $invoice->amount_halalas, 'currency' => $invoice->currency, 'reference' => $invoice->reference, 'webhook_url' => url('/api/integrations/payment/'.$invoice->company_id.'/webhook')])->throw()->json();
                    $url = $body['checkout_url'] ?? null;
                    $invoice->provider_payment_id = $body['id'] ?? null;
                }
            } catch (\Throwable $e) {
                abort(502, 'تعذر إنشاء رابط الدفع من البوابة');
            }
        }
        abort_unless(filled($url), 502, 'لم تُرجع بوابة الدفع رابطًا صالحًا');
        $invoice->update(['payment_provider' => $provider, 'checkout_url' => $url, 'status' => 'payment_link_sent']);
        $audit->record($request, 'sales_invoice.payment_link_created', 'sales_invoice', $invoice);

        return ['ok' => true, 'checkoutUrl' => $url, 'invoice' => $invoice];
    }

    public function decideApproval(Request $request, ApprovalRequest $approval, AuditService $audit)
    {
        $this->authorizeCompany($request, $approval->company_id);
        abort_unless($approval->status === 'pending', 409, 'تم اتخاذ قرار مسبقًا');
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => 'nullable|string|max:1000']);
        DB::transaction(function () use ($request, $approval, $audit, $data) {
            $approval->update(['status' => $data['decision'], 'reason' => $data['reason'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            if ($approval->subject_type === 'sales_quote') {
                SalesQuote::query()->where('id', $approval->subject_id)->where('company_id', $approval->company_id)->update(['status' => $data['decision'] === 'approved' ? 'approved' : 'rejected', 'approved_at' => $data['decision'] === 'approved' ? now() : null, 'approved_by' => $data['decision'] === 'approved' ? $request->user()->id : null]);
            }
            if ($approval->subject_type === 'sales_invoice') {
                SalesInvoice::query()->where('id', $approval->subject_id)->where('company_id', $approval->company_id)->update(['status' => $data['decision'] === 'approved' ? 'refund_approved' : 'paid']);
            }
            $audit->record($request, 'approval.'.$data['decision'], 'approval_request', $approval);
        });

        return ['ok' => true, 'approval' => $approval];
    }

    public function requestRefund(Request $request, SalesInvoice $invoice, AuditService $audit)
    {
        $this->authorizeCompany($request, $invoice->company_id);
        abort_unless($invoice->status === 'paid', 409, 'لا يمكن طلب استرداد لفاتورة غير مدفوعة');
        $data = $request->validate(['amountHalalas' => 'required|integer|min:1|max:'.$invoice->amount_halalas, 'reason' => 'required|string|max:1000']);
        $approval = ApprovalRequest::query()->create(['company_id' => $invoice->company_id, 'type' => 'refund', 'subject_type' => 'sales_invoice', 'subject_id' => $invoice->id, 'status' => 'pending', 'payload' => ['amountHalalas' => $data['amountHalalas'], 'invoiceReference' => $invoice->reference], 'reason' => $data['reason'], 'requested_by' => $request->user()->id]);
        $invoice->update(['status' => 'refund_pending']);
        $audit->record($request, 'refund.requested', 'approval_request', $approval);

        return response()->json(['ok' => true, 'approval' => $approval], 201);
    }

    public function storeIntegration(Request $request, AuditService $audit)
    {
        $data = $this->validateIntegration($request);
        $model = IntegrationConnection::query()->create(['company_id' => $this->company($request), 'provider' => $data['provider'], 'name' => $data['name'], 'category' => $data['category'], 'status' => 'draft', 'encrypted_config' => $data['config'] ?? []]);
        $audit->record($request, 'integration.created', 'integration_connection', $model);

        return response()->json(['ok' => true, 'integration' => $model->makeHidden(['encrypted_config'])], 201);
    }

    public function updateIntegration(Request $request, IntegrationConnection $integration, AuditService $audit)
    {
        $this->authorizeCompany($request, $integration->company_id);
        $data = $this->validateIntegration($request, true);
        $config = $integration->encrypted_config ?? [];
        foreach (($data['config'] ?? []) as $key => $value) {
            if (filled($value)) {
                $config[$key] = $value;
            }
        }
        $integration->update(['name' => $data['name'] ?? $integration->name, 'category' => $data['category'] ?? $integration->category, 'encrypted_config' => $config, 'status' => 'draft', 'last_error' => null]);
        $audit->record($request, 'integration.updated', 'integration_connection', $integration);

        return ['ok' => true, 'integration' => $integration->makeHidden(['encrypted_config'])];
    }

    public function testIntegration(Request $request, IntegrationConnection $integration, AuditService $audit, MyFatoorahService $myFatoorah)
    {
        $this->authorizeCompany($request, $integration->company_id);
        $config = $integration->encrypted_config ?? [];
        $ok = true;
        $error = null;
        try {
            if ($integration->provider === 'myfatoorah') {
                $myFatoorah->test($integration);
            } elseif ($integration->provider === 'openai') {
                Http::timeout(20)->withToken($config['api_key'] ?? '')->get(rtrim($config['base_url'] ?? 'https://api.openai.com/v1', '/').'/models')->throw();
            } elseif (filled($config['api_url'] ?? null)) {
                Http::timeout(10)->withToken($config['secret_key'] ?? '')->get(rtrim($config['api_url'], '/').'/health')->throw();
            } else {
                throw new \RuntimeException('بيانات الاتصال غير مكتملة');
            }
        } catch (\Throwable $e) {
            $ok = false;
            $error = 'فشل اختبار الاتصال: '.mb_substr($e->getMessage(), 0, 160);
        }
        $integration->update(['last_tested_at' => now(), 'last_test_status' => $ok ? 'success' : 'failed', 'last_error' => $error, 'status' => $ok ? 'active' : 'error']);
        $audit->record($request, 'integration.tested', 'integration_connection', $integration, ['ok' => $ok]);

        return response()->json(['ok' => $ok, 'message' => $ok ? 'الاتصال ناجح' : $error], $ok ? 200 : 422);
    }

    public function destroyIntegration(Request $request, IntegrationConnection $integration, AuditService $audit)
    {
        $this->authorizeCompany($request, $integration->company_id);
        $audit->record($request, 'integration.deleted', 'integration_connection', $integration);
        $integration->delete();

        return ['ok' => true];
    }

    private function validateIntegration(Request $request, bool $update = false): array
    {
        $prefix = $update ? 'sometimes' : 'required';

        return $request->validate([
            'provider' => [$prefix, Rule::in(['meta', 'wasender', 'myfatoorah', 'moyasar', 'hyperpay', 'openai', 'custom'])],
            'name' => $prefix.'|string|max:160', 'category' => [$prefix, Rule::in(['whatsapp', 'payment', 'ai', 'crm', 'erp', 'booking'])],
            'config' => 'nullable|array', 'config.api_url' => 'nullable|url', 'config.secret_key' => 'nullable|string|max:2000',
            'config.api_token' => 'nullable|string|min:20|max:4000', 'config.webhook_secret' => 'nullable|string|min:16|max:255',
            'config.mode' => ['nullable', Rule::in(['test', 'live'])], 'config.language' => ['nullable', Rule::in(['AR', 'EN'])],
            'config.api_key' => 'nullable|string|min:20|max:4000', 'config.model' => 'nullable|string|max:100', 'config.base_url' => 'nullable|url',
        ]);
    }

    private function company(Request $request): string
    {
        $id = $request->input('companyId', $request->user()->company_id);
        abort_unless($id && $request->user()->canAccessCompany($id), 403);

        return $id;
    }

    private function authorizeCompany(Request $request, ?string $id): void
    {
        abort_unless($request->user()->canAccessCompany($id), 403, 'السجل تابع لشركة أخرى');
    }

    private function reference(string $prefix): string
    {
        return $prefix.'-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
    }
}
