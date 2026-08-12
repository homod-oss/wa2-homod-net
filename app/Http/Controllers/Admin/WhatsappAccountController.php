<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WhatsappAccount;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WhatsappAccountController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $request->query('companyId');
        if ($companyId) {
            abort_unless($request->user()->canAccessCompany($companyId), 403);
        }
        $query = WhatsappAccount::query()->with('company')
            ->when(! $request->user()->is_super_admin, fn ($q) => $q->where('company_id', $request->user()->company_id))
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId));

        return [
            'ok' => true,
            'numbers' => $query->orderByDesc('is_default')->orderBy('name')->get()->map(fn ($a) => $this->row($a)),
            'serverWasenderConfigured' => filled(config('services.wasender.api_key')),
        ];
    }

    public function recoverWasender(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'companyId' => ['required', 'uuid', 'exists:companies,id'],
            'phoneNumber' => ['nullable', 'regex:/^\+?[1-9]\d{8,14}$/'],
        ]);
        $companyId = $data['companyId'];
        abort_unless($request->user()->canAccessCompany($companyId), 403);

        $existing = WhatsappAccount::query()
            ->where('company_id', $companyId)
            ->where('provider', 'wasender')
            ->orderByDesc('is_default')
            ->first();
        if ($existing) {
            return ['ok' => true, 'number' => $this->row($existing->load('company')), 'recovered' => false];
        }

        $candidateQuery = WhatsappAccount::query()->withoutGlobalScopes()->where('provider', 'wasender');
        $candidate = (clone $candidateQuery)->count() === 1 ? $candidateQuery->first() : null;
        if (! $candidate && WhatsappAccount::query()->withoutGlobalScopes()->count() === 1 && filled(config('services.wasender.api_key'))) {
            $candidate = WhatsappAccount::query()->withoutGlobalScopes()->first();
        }

        if ($candidate) {
            $candidate->forceFill([
                'company_id' => $companyId,
                'provider' => 'wasender',
                'assistant_enabled' => true,
                'is_default' => true,
            ])->save();
            WhatsappAccount::query()->where('company_id', $companyId)->whereKeyNot($candidate->id)->update(['is_default' => false]);
            $audit->record($request, 'whatsapp_account.recovered', 'whatsapp_account', $candidate, ['company_id' => $companyId, 'source' => 'existing_channel']);

            return ['ok' => true, 'number' => $this->row($candidate->fresh('company')), 'recovered' => true];
        }

        $token = (string) config('services.wasender.api_key');
        abort_if($token === '', 422, 'لا توجد قناة سابقة أو مفتاح WaSenderAPI محفوظ على الخادم. أضف الرقم من قسم قنوات واتساب.');
        $phone = $data['phoneNumber'] ?? $this->wasenderPhoneFromStatus($token);
        if (! $phone) {
            return response()->json([
                'ok' => false,
                'requiresPhoneNumber' => true,
                'message' => 'مفتاح WaSenderAPI موجود، لكن تعذر قراءة رقم الجلسة تلقائيًا. أدخل رقم واتساب بصيغة دولية لإكمال الربط.',
            ], 422);
        }

        $account = WhatsappAccount::query()->create([
            'company_id' => $companyId,
            'name' => 'WaSenderAPI — سواعد عربية',
            'department' => 'customer_service',
            'provider' => 'wasender',
            'phone_number' => $phone,
            'phone_number_id' => 'wasender-'.Str::uuid(),
            'status' => 'draft',
            'is_default' => true,
            'assistant_enabled' => true,
        ]);
        $audit->record($request, 'whatsapp_account.recovered', 'whatsapp_account', $account, ['company_id' => $companyId, 'source' => 'server_configuration']);

        return response()->json(['ok' => true, 'number' => $this->row($account->load('company')), 'recovered' => true], 201);
    }

    public function store(Request $request, AuditService $audit)
    {
        $request->validate(['companyId' => ['nullable', 'uuid', 'exists:companies,id']]);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'department' => ['required', 'string', 'max:80'], 'provider' => ['nullable', Rule::in(['meta', 'wasender'])], 'phoneNumber' => ['required', 'regex:/^\+?[1-9]\d{8,14}$/'], 'phoneNumberId' => ['nullable', 'string', 'max:100', 'unique:whatsapp_accounts,phone_number_id'], 'businessAccountId' => ['nullable', 'string', 'max:100'], 'appKey' => ['nullable', 'regex:/^\d{5,40}$/'], 'appSecret' => ['nullable', 'string', 'min:16', 'max:128'], 'wasenderApiKey' => ['nullable', 'string', 'min:32', 'max:255'], 'wasenderWebhookSecret' => ['nullable', 'string', 'min:16', 'max:255'], 'accessTokenSecretRef' => ['nullable', 'regex:/^[A-Z][A-Z0-9_]{2,80}$/'], 'appSecretSecretRef' => ['nullable', 'regex:/^[A-Z][A-Z0-9_]{2,80}$/'], 'verifyTokenSecretRef' => ['nullable', 'regex:/^[A-Z][A-Z0-9_]{2,80}$/'], 'certificateTemplate' => ['nullable', 'regex:/^[a-z0-9_]{1,160}$/'], 'templateLanguage' => ['nullable', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'], 'graphVersion' => ['nullable', 'regex:/^v\d{2}\.0$/']]);
        $companyId = $request->user()->is_super_admin ? ($request->input('companyId') ?: $request->user()->company_id) : $request->user()->company_id;
        abort_unless($companyId, 422, 'يجب اختيار الشركة');
        $provider = $data['provider'] ?? 'meta';
        if ($provider === 'meta' && blank($data['phoneNumberId'] ?? null)) {
            abort(422, 'معرّف الرقم لدى Meta مطلوب');
        }
        if ($provider === 'wasender' && blank($data['wasenderApiKey'] ?? null) && blank(config('services.wasender.api_key'))) {
            abort(422, 'مفتاح WasenderAPI مطلوب');
        }
        $phoneNumberId = $data['phoneNumberId'] ?? 'wasender-'.Str::uuid();
        $a = WhatsappAccount::query()->create(['name' => $data['name'], 'department' => $data['department'], 'provider' => $provider, 'phone_number' => $data['phoneNumber'], 'phone_number_id' => $phoneNumberId, 'business_account_id' => $data['businessAccountId'] ?? null, 'app_id' => $data['appKey'] ?? null, 'app_secret' => filled($data['appSecret'] ?? null) ? $data['appSecret'] : null, 'api_key' => filled($data['wasenderApiKey'] ?? null) ? $data['wasenderApiKey'] : null, 'webhook_secret' => filled($data['wasenderWebhookSecret'] ?? null) ? $data['wasenderWebhookSecret'] : null, 'access_token_secret_ref' => $data['accessTokenSecretRef'] ?? null, 'app_secret_secret_ref' => $data['appSecretSecretRef'] ?? null, 'verify_token_secret_ref' => $data['verifyTokenSecretRef'] ?? null, 'certificate_template' => $data['certificateTemplate'] ?? null, 'template_language' => $data['templateLanguage'] ?? 'ar', 'graph_version' => $data['graphVersion'] ?? config('services.whatsapp.graph_version'), 'status' => 'draft', 'is_default' => ! WhatsappAccount::query()->exists()]);
        $a->update(['company_id' => $companyId]);
        if (! WhatsappAccount::query()->where('company_id', $companyId)->whereKeyNot($a->id)->exists()) {
            $a->update(['is_default' => true]);
        }
        $audit->record($request, 'whatsapp_account.created', 'whatsapp_account', $a);

        return response()->json(['ok' => true, 'number' => $this->row($a)], 201);
    }

    public function update(Request $request, WhatsappAccount $whatsappNumber, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($whatsappNumber->company_id), 403, 'قناة واتساب تابعة لشركة أخرى');
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'department' => ['sometimes', 'string', 'max:80'], 'provider' => ['sometimes', Rule::in(['meta', 'wasender'])], 'status' => ['sometimes', Rule::in(['draft', 'active', 'disabled', 'error'])], 'isDefault' => ['sometimes', 'boolean'], 'assistantEnabled' => ['sometimes', 'boolean'], 'appKey' => ['sometimes', 'nullable', 'regex:/^\d{5,40}$/'], 'appSecret' => ['sometimes', 'nullable', 'string', 'min:16', 'max:128'], 'wasenderApiKey' => ['sometimes', 'nullable', 'string', 'min:32', 'max:255'], 'wasenderWebhookSecret' => ['sometimes', 'nullable', 'string', 'min:16', 'max:255'], 'certificateTemplate' => ['sometimes', 'nullable', 'regex:/^[a-z0-9_]{1,160}$/'], 'templateLanguage' => ['sometimes', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/']]);
        DB::transaction(function () use ($data, $whatsappNumber) {
            if (($data['isDefault'] ?? false) === true) {
                WhatsappAccount::query()->where('company_id', $whatsappNumber->company_id)->whereKeyNot($whatsappNumber->id)->update(['is_default' => false]);
            }

            $updates = ['name' => $data['name'] ?? $whatsappNumber->name, 'department' => $data['department'] ?? $whatsappNumber->department, 'provider' => $data['provider'] ?? $whatsappNumber->provider, 'status' => $data['status'] ?? $whatsappNumber->status, 'is_default' => $data['isDefault'] ?? $whatsappNumber->is_default, 'assistant_enabled' => $data['assistantEnabled'] ?? $whatsappNumber->assistant_enabled, 'app_id' => array_key_exists('appKey', $data) ? $data['appKey'] : $whatsappNumber->app_id, 'certificate_template' => array_key_exists('certificateTemplate', $data) ? $data['certificateTemplate'] : $whatsappNumber->certificate_template, 'template_language' => $data['templateLanguage'] ?? $whatsappNumber->template_language];
            if (filled($data['appSecret'] ?? null)) {
                $updates['app_secret'] = $data['appSecret'];
            }
            if (filled($data['wasenderApiKey'] ?? null)) {
                $updates['api_key'] = $data['wasenderApiKey'];
            }
            if (filled($data['wasenderWebhookSecret'] ?? null)) {
                $updates['webhook_secret'] = $data['wasenderWebhookSecret'];
            }
            $whatsappNumber->update($updates);
        });
        $auditData = $data;
        foreach (['appSecret', 'wasenderApiKey', 'wasenderWebhookSecret'] as $secretField) {
            if (array_key_exists($secretField, $auditData)) {
                $auditData[$secretField] = '[updated]';
            }
        }
        $audit->record($request, 'whatsapp_account.updated', 'whatsapp_account', $whatsappNumber, $auditData);

        return ['ok' => true, 'number' => $this->row($whatsappNumber->fresh())];
    }

    public function test(Request $request, WhatsappAccount $whatsappNumber, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($whatsappNumber->company_id), 403, 'قناة واتساب تابعة لشركة أخرى');
        if ($whatsappNumber->provider === 'wasender') {
            return $this->testWasender($request, $whatsappNumber, $audit);
        }
        $token = $whatsappNumber->access_token_secret_ref ? getenv($whatsappNumber->access_token_secret_ref) : config('services.whatsapp.access_token');
        if (! $token) {
            $whatsappNumber->update(['last_test_status' => 'error', 'last_test_error' => 'Access token secret is not configured', 'last_test_at' => now()]);
            abort(422, 'سر الاتصال غير مهيأ على الخادم');
        }try {
            Http::timeout(12)->withToken($token)->get('https://graph.facebook.com/'.$whatsappNumber->graph_version.'/'.$whatsappNumber->phone_number_id)->throw();
            $whatsappNumber->update(['last_test_status' => 'success', 'last_test_error' => null, 'last_test_at' => now(), 'status' => 'active']);
        } catch (\Throwable $e) {
            $whatsappNumber->update(['last_test_status' => 'error', 'last_test_error' => mb_substr($e->getMessage(), 0, 1000), 'last_test_at' => now(), 'status' => 'error']);
            abort(502, 'فشل اختبار اتصال Meta');
        }$audit->record($request, 'whatsapp_account.tested', 'whatsapp_account', $whatsappNumber, ['result' => 'success']);

        return ['ok' => true, 'number' => $this->row($whatsappNumber->fresh())];
    }

    private function testWasender(Request $request, WhatsappAccount $whatsappNumber, AuditService $audit)
    {
        $token = $whatsappNumber->api_key ?: config('services.wasender.api_key');
        if (! $token) {
            $whatsappNumber->update(['last_test_status' => 'error', 'last_test_error' => 'WasenderAPI key is not configured', 'last_test_at' => now()]);
            abort(422, 'مفتاح WasenderAPI غير مهيأ');
        }
        try {
            $response = Http::timeout(12)->withToken($token)->get(rtrim(config('services.wasender.base_url'), '/').'/api/status')->throw()->json();
            $status = (string) ($response['status'] ?? data_get($response, 'data.status', 'unknown'));
            if ($status !== 'connected') {
                throw new \RuntimeException('Wasender session status: '.$status);
            }
            $whatsappNumber->update(['last_test_status' => 'success', 'last_test_error' => null, 'last_test_at' => now(), 'status' => 'active']);
        } catch (\Throwable $e) {
            $whatsappNumber->update([
                'last_test_status' => 'error',
                'last_test_error' => mb_substr($e->getMessage(), 0, 1000),
                'last_test_at' => now(),
            ]);
            abort(502, 'فشل اختبار اتصال WasenderAPI');
        }
        $audit->record($request, 'whatsapp_account.tested', 'whatsapp_account', $whatsappNumber, ['provider' => 'wasender', 'result' => 'success']);

        return ['ok' => true, 'number' => $this->row($whatsappNumber->fresh())];
    }

    private function wasenderPhoneFromStatus(string $token): ?string
    {
        try {
            $status = Http::timeout(12)->withToken($token)
                ->get(rtrim((string) config('services.wasender.base_url'), '/').'/api/status')
                ->throw()->json();
            foreach (['phoneNumber', 'phone', 'data.phoneNumber', 'data.phone', 'data.user.phone', 'data.user.id', 'data.me.id'] as $path) {
                $raw = (string) data_get($status, $path, '');
                $digits = preg_replace('/\D/', '', preg_replace('/@.+$/', '', $raw));
                if (is_string($digits) && preg_match('/^[1-9]\d{8,14}$/', $digits)) {
                    return '+'.$digits;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public function revealMetaCredentials(Request $request, AuditService $audit)
    {
        abort_unless($request->user()?->role === 'admin', 403, 'عرض App Secret متاح لمدير النظام فقط');
        $data = $request->validate([
            'currentPassword' => ['required', 'string', 'max:255'],
            'whatsappAccountId' => ['nullable', 'uuid'],
        ]);
        abort_unless(Hash::check($data['currentPassword'], (string) $request->user()->password), 422, 'كلمة المرور الحالية غير صحيحة');

        $account = filled($data['whatsappAccountId'] ?? null)
            ? WhatsappAccount::query()->findOrFail($data['whatsappAccountId'])
            : WhatsappAccount::query()->orderByDesc('is_default')->orderByDesc('status')->first();
        abort_unless(! $account || $request->user()->canAccessCompany($account->company_id), 403, 'قناة واتساب تابعة لشركة أخرى');
        $appKey = (string) ($account?->app_id ?: config('services.whatsapp.app_id') ?: '');
        $appSecret = (string) ($account?->app_secret ?: '');
        $source = filled($account?->app_secret) ? 'encrypted_database' : 'server_config';

        if ($appSecret === '' && $account?->app_secret_secret_ref) {
            $referencedSecret = getenv($account->app_secret_secret_ref);
            if ($referencedSecret !== false && $referencedSecret !== '') {
                $appSecret = (string) $referencedSecret;
                $source = 'server_secret_reference';
            }
        }
        if ($appSecret === '') {
            $appSecret = (string) (config('services.whatsapp.app_secret') ?: '');
        }
        abort_if($appSecret === '', 422, 'App Secret غير مهيأ على الخادم');

        $audit->record($request, 'whatsapp_meta_credentials.revealed', 'whatsapp_account', $account, [
            'credential' => 'meta_app_secret',
            'source' => $source,
        ]);

        return response()->json([
            'ok' => true,
            'appKey' => $appKey,
            'appSecret' => $appSecret,
            'expiresInSeconds' => 60,
        ])->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    private function row(WhatsappAccount $a): array
    {
        $provider = $a->provider ?: 'meta';

        return [
            'id' => $a->id, 'companyId' => $a->company_id, 'companyName' => $a->company?->name,
            'name' => $a->name, 'department' => $a->department, 'provider' => $provider,
            'providerLabel' => $provider === 'wasender' ? 'WasenderAPI' : 'Meta Cloud API',
            'phoneNumber' => $a->phone_number, 'phoneNumberMasked' => '••••'.substr(preg_replace('/\D/', '', $a->phone_number), -4),
            'phoneNumberId' => $a->phone_number_id, 'appKey' => $a->app_id ?: config('services.whatsapp.app_id'),
            'appKeyConfigured' => filled($a->app_id) || filled(config('services.whatsapp.app_id')),
            'status' => $a->status, 'isDefault' => $a->is_default,
            'assistantEnabled' => $a->assistant_enabled,
            'certificateTemplate' => $a->certificate_template, 'templateLanguage' => $a->template_language,
            'accessTokenConfigured' => $provider === 'wasender' ? filled($a->api_key) || filled(config('services.wasender.api_key')) : ($a->access_token_secret_ref ? getenv($a->access_token_secret_ref) !== false : filled(config('services.whatsapp.access_token'))),
            'apiKeyConfigured' => filled($a->api_key) || filled(config('services.wasender.api_key')),
            'webhookSecretConfigured' => filled($a->webhook_secret) || filled(config('services.wasender.webhook_secret')),
            'wasenderWebhookUrl' => url('/api/whatsapp/wasender/webhook').'?account='.$a->id,
            'appSecretConfigured' => filled($a->app_secret) || ($a->app_secret_secret_ref ? getenv($a->app_secret_secret_ref) !== false : filled(config('services.whatsapp.app_secret'))),
            'verifyTokenConfigured' => $a->verify_token_secret_ref ? getenv($a->verify_token_secret_ref) !== false : filled(config('services.whatsapp.verify_token')),
            'lastTestStatus' => $a->last_test_status, 'lastTestAt' => $a->last_test_at?->toIso8601String(),
            'lastSendStatus' => $a->last_send_status, 'lastSendAt' => $a->last_send_at?->toIso8601String(),
            'lastWebhookEvent' => $a->last_webhook_event, 'lastWebhookAt' => $a->last_webhook_at?->toIso8601String(),
        ];
    }
}
