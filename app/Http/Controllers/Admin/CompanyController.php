<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\NavigationItem;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $query = Company::query()->withCount(['employees', 'whatsappAccounts'])->orderBy('name');
        if (! $request->user()->is_super_admin) {
            $query->whereKey($request->user()->company_id);
        }

        return ['ok' => true, 'companies' => $query->get()->map(fn (Company $company) => $this->row($company))];
    }

    public function store(Request $request, AuditService $audit)
    {
        abort_unless($request->user()->is_super_admin, 403, 'إضافة الشركات متاحة للمدير العام فقط');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['required', 'alpha_dash', 'max:60', 'unique:companies,code'],
            'commercialRegistration' => ['nullable', 'string', 'max:40'],
            'taxNumber' => ['nullable', 'string', 'max:40'],
        ]);
        $company = Company::query()->create([
            'name' => $data['name'], 'code' => $data['code'],
            'commercial_registration' => $data['commercialRegistration'] ?? null,
            'tax_number' => $data['taxNumber'] ?? null, 'status' => 'active',
        ]);
        $templateItems = NavigationItem::query()->where('company_id', '!=', $company->id)->orderBy('sort_order')->get();
        foreach ($templateItems as $item) {
            NavigationItem::query()->create([
                'company_id' => $company->id, 'section_key' => $item->section_key, 'label' => $item->label,
                'icon' => $item->icon, 'permission' => $item->permission, 'sort_order' => $item->sort_order,
                'is_visible' => $item->is_visible,
            ]);
        }
        $audit->record($request, 'company.created', 'company', $company);

        return response()->json(['ok' => true, 'company' => $this->row($company)], 201);
    }

    public function update(Request $request, Company $company, AuditService $audit)
    {
        abort_unless($request->user()->is_super_admin, 403, 'تعديل الشركات متاح للمدير العام فقط');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'],
            'code' => ['sometimes', 'alpha_dash', 'max:60', Rule::unique('companies', 'code')->ignore($company->id)],
            'commercialRegistration' => ['sometimes', 'nullable', 'string', 'max:40'],
            'taxNumber' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);
        $company->update([
            'name' => $data['name'] ?? $company->name,
            'code' => $data['code'] ?? $company->code,
            'commercial_registration' => array_key_exists('commercialRegistration', $data) ? $data['commercialRegistration'] : $company->commercial_registration,
            'tax_number' => array_key_exists('taxNumber', $data) ? $data['taxNumber'] : $company->tax_number,
            'status' => $data['status'] ?? $company->status,
        ]);
        $audit->record($request, 'company.updated', 'company', $company, $data);

        return ['ok' => true, 'company' => $this->row($company->fresh(['employees', 'whatsappAccounts']))];
    }

    public function destroy(Request $request, Company $company, AuditService $audit)
    {
        abort_unless($request->user()->is_super_admin, 403, 'حذف الشركات متاح للمدير العام فقط');
        abort_if($request->user()->company_id === $company->id, 422, 'لا يمكن حذف الشركة المرتبطة بحسابك الحالي');
        abort_if(Company::query()->count() <= 1, 422, 'يجب الإبقاء على شركة واحدة على الأقل');

        $protectedRelations = [
            'users' => 'موظفين',
            'whatsapp_accounts' => 'قنوات واتساب',
            'customers' => 'عملاء',
            'conversations' => 'محادثات',
            'bookings' => 'حجوزات',
            'sales_opportunities' => 'فرص مبيعات',
            'sales_orders' => 'طلبات',
            'sales_invoices' => 'فواتير',
        ];
        $dependencies = [];
        foreach ($protectedRelations as $table => $label) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $count = DB::table($table)->where('company_id', $company->id)->count();
                if ($count > 0) {
                    $dependencies[] = $label.' ('.$count.')';
                }
            }
        }
        abort_if($dependencies !== [], 422, 'لا يمكن حذف الشركة لوجود بيانات مرتبطة: '.implode('، ', $dependencies).'. يمكن تعطيلها بدلًا من الحذف.');

        $snapshot = $this->row($company);
        $audit->record($request, 'company.deleted', 'company', $company, $snapshot);
        $company->delete();

        return ['ok' => true, 'message' => 'تم حذف الشركة'];
    }

    private function row(Company $company): array
    {
        return [
            'id' => $company->id, 'name' => $company->name, 'code' => $company->code,
            'commercialRegistration' => $company->commercial_registration, 'taxNumber' => $company->tax_number,
            'status' => $company->status, 'employeesCount' => $company->employees_count ?? $company->employees()->count(),
            'whatsappAccountsCount' => $company->whatsapp_accounts_count ?? $company->whatsappAccounts()->count(),
        ];
    }
}
