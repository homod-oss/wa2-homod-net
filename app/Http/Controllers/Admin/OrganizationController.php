<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->companyId($request, $request->query('companyId'));
        $branches = Branch::query()->withCount(['departments', 'employees'])->where('company_id', $companyId)->orderBy('name')->get();
        $departments = Department::query()->with(['branch'])->withCount('employees')->where('company_id', $companyId)->orderBy('name')->get();

        return ['ok' => true,
            'branches' => $branches->map(fn ($b) => ['id' => $b->id, 'companyId' => $b->company_id, 'name' => $b->name, 'code' => $b->code, 'city' => $b->city, 'address' => $b->address, 'status' => $b->status, 'departmentsCount' => $b->departments_count, 'employeesCount' => $b->employees_count]),
            'departments' => $departments->map(fn ($d) => ['id' => $d->id, 'companyId' => $d->company_id, 'branchId' => $d->branch_id, 'branchName' => $d->branch?->name, 'name' => $d->name, 'code' => $d->code, 'description' => $d->description, 'status' => $d->status, 'employeesCount' => $d->employees_count]),
        ];
    }

    public function storeBranch(Request $request, AuditService $audit)
    {
        $companyId = $this->companyId($request, $request->input('companyId'));
        $data = $request->validate(['name' => ['required', 'string', 'max:180'], 'code' => ['required', 'alpha_dash', 'max:60', Rule::unique('branches')->where('company_id', $companyId)], 'city' => ['nullable', 'string', 'max:120'], 'address' => ['nullable', 'string', 'max:1000']]);
        $branch = Branch::query()->create($data + ['company_id' => $companyId, 'status' => 'active']);
        $audit->record($request, 'branch.created', 'branch', $branch);

        return response()->json(['ok' => true], 201);
    }

    public function updateBranch(Request $request, Branch $branch, AuditService $audit)
    {
        $this->assertAccess($request, $branch->company_id);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:180'], 'code' => ['sometimes', 'alpha_dash', 'max:60', Rule::unique('branches')->where('company_id', $branch->company_id)->ignore($branch->id)], 'city' => ['sometimes', 'nullable', 'string', 'max:120'], 'address' => ['sometimes', 'nullable', 'string', 'max:1000'], 'status' => ['sometimes', Rule::in(['active', 'inactive'])]]);
        $branch->update($data);
        $audit->record($request, 'branch.updated', 'branch', $branch, $data);

        return ['ok' => true];
    }

    public function destroyBranch(Request $request, Branch $branch, AuditService $audit)
    {
        $this->assertAccess($request, $branch->company_id);
        abort_if($branch->employees()->exists() || $branch->departments()->exists(), 409, 'انقل الموظفين والأقسام أو عطّل الفرع قبل الحذف');
        $audit->record($request, 'branch.deleted', 'branch', $branch);
        $branch->delete();

        return ['ok' => true];
    }

    public function storeDepartment(Request $request, AuditService $audit)
    {
        $companyId = $this->companyId($request, $request->input('companyId'));
        $data = $request->validate(['name' => ['required', 'string', 'max:180'], 'code' => ['required', 'alpha_dash', 'max:80', Rule::unique('departments')->where('company_id', $companyId)], 'branchId' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $companyId)], 'description' => ['nullable', 'string', 'max:2000']]);
        $department = Department::query()->create(['company_id' => $companyId, 'branch_id' => $data['branchId'] ?? null, 'name' => $data['name'], 'code' => $data['code'], 'description' => $data['description'] ?? null, 'status' => 'active']);
        $audit->record($request, 'department.created', 'department', $department);

        return response()->json(['ok' => true], 201);
    }

    public function updateDepartment(Request $request, Department $department, AuditService $audit)
    {
        $this->assertAccess($request, $department->company_id);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:180'], 'code' => ['sometimes', 'alpha_dash', 'max:80', Rule::unique('departments')->where('company_id', $department->company_id)->ignore($department->id)], 'branchId' => ['sometimes', 'nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $department->company_id)], 'description' => ['sometimes', 'nullable', 'string', 'max:2000'], 'status' => ['sometimes', Rule::in(['active', 'inactive'])]]);
        $department->update(['name' => $data['name'] ?? $department->name, 'code' => $data['code'] ?? $department->code, 'branch_id' => array_key_exists('branchId', $data) ? $data['branchId'] : $department->branch_id, 'description' => array_key_exists('description', $data) ? $data['description'] : $department->description, 'status' => $data['status'] ?? $department->status]);
        $audit->record($request, 'department.updated', 'department', $department, $data);

        return ['ok' => true];
    }

    public function destroyDepartment(Request $request, Department $department, AuditService $audit)
    {
        $this->assertAccess($request, $department->company_id);
        abort_if($department->employees()->exists(), 409, 'انقل الموظفين أو عطّل القسم قبل الحذف');
        $audit->record($request, 'department.deleted', 'department', $department);
        $department->delete();

        return ['ok' => true];
    }

    private function companyId(Request $request, ?string $requested): string
    {
        $id = $request->user()->is_super_admin ? ($requested ?: $request->user()->company_id) : $request->user()->company_id;
        abort_unless($id && Company::query()->whereKey($id)->exists(), 422, 'يجب اختيار شركة صحيحة');

        return $id;
    }

    private function assertAccess(Request $request, string $companyId): void
    {
        abort_unless($request->user()->canAccessCompany($companyId), 403, 'السجل تابع لشركة أخرى');
    }
}
