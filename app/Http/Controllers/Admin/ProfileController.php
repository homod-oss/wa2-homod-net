<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function me(Request $request)
    {
        $u = $request->user();
        $u->forceFill(['last_seen_at' => now()])->save();

        return ['ok' => true, 'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'department' => $u->department, 'status' => $u->status, 'companyId' => $u->company_id, 'companyName' => $u->company?->name, 'isSuperAdmin' => $u->is_super_admin, 'permissions' => $u->permissionList()];
    }

    public function availability(Request $request, AuditService $audit)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['available', 'busy', 'offline'])], 'maxActiveConversations' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $request->user()->update(['availability_status' => $data['status'], 'max_active_conversations' => $data['maxActiveConversations'] ?? $request->user()->max_active_conversations, 'last_seen_at' => now()]);
        $audit->record($request, 'employee.availability_changed', 'user', $request->user(), $data);

        return ['ok' => true, 'availabilityStatus' => $request->user()->availability_status, 'maxActiveConversations' => $request->user()->max_active_conversations];
    }

    public function assignees(Request $request)
    {
        $rows = User::query()->with(['company', 'branch', 'departmentRecord'])->where('status', 'active')
            ->when(! $request->user()->is_super_admin, fn ($q) => $q->where('company_id', $request->user()->company_id))
            ->when(! in_array($request->user()->role, ['admin', 'manager'], true), fn ($q) => $q->where('department', $request->user()->department))->orderBy('name')->get();

        return ['ok' => true, 'employees' => $rows->map(fn ($u) => $this->row($u)), 'assignees' => $rows->map(fn ($u) => $this->row($u))];
    }

    public function index(Request $request)
    {
        $rows = User::query()->with(['company', 'branch', 'departmentRecord'])->when(! $request->user()->is_super_admin, fn ($q) => $q->where('company_id', $request->user()->company_id))->orderBy('name')->get();

        return ['ok' => true, 'employees' => $rows->map(fn ($u) => $this->row($u))];
    }

    public function store(Request $request, AuditService $audit)
    {
        $companyId = $request->user()->is_super_admin ? ($request->input('companyId') ?: $request->user()->company_id) : $request->user()->company_id;
        abort_unless($companyId, 422, 'يجب اختيار الشركة');
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email', 'unique:users,email'], 'password' => ['required', 'string', 'min:12'], 'companyId' => ['nullable', 'uuid', 'exists:companies,id'], 'branchId' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $companyId)], 'departmentId' => ['nullable', 'uuid', Rule::exists('departments', 'id')->where('company_id', $companyId)], 'role' => ['required', Rule::in(array_keys(User::ROLE_PERMISSIONS))], 'department' => ['required', 'string', 'max:80'], 'permissions' => ['nullable', 'array'], 'permissions.*' => ['string', 'max:80'], 'status' => ['nullable', Rule::in(['active', 'inactive'])]]);
        $plain = $data['password'];
        unset($data['password']);
        unset($data['companyId']);
        $branchId = $data['branchId'] ?? null;
        $departmentId = $data['departmentId'] ?? null;
        unset($data['branchId'], $data['departmentId']);
        $user = User::query()->create($data + ['company_id' => $companyId, 'branch_id' => $branchId, 'department_id' => $departmentId, 'password' => Hash::make($plain), 'status' => $data['status'] ?? 'active']);
        $audit->record($request, 'employee.created', 'user', $user, ['role' => $user->role]);

        return response()->json(['ok' => true, 'employee' => $this->row($user)], 201);
    }

    public function update(Request $request, User $employee, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($employee->company_id), 403);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:160'], 'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($employee->id)], 'role' => ['sometimes', Rule::in(array_keys(User::ROLE_PERMISSIONS))], 'department' => ['sometimes', 'string', 'max:80'], 'branchId' => ['sometimes', 'nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $employee->company_id)], 'departmentId' => ['sometimes', 'nullable', 'uuid', Rule::exists('departments', 'id')->where('company_id', $employee->company_id)], 'status' => ['sometimes', Rule::in(['active', 'inactive'])], 'availabilityStatus' => ['sometimes', Rule::in(['available', 'busy', 'offline'])], 'maxActiveConversations' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $employee->update(['name' => $data['name'] ?? $employee->name, 'email' => $data['email'] ?? $employee->email, 'role' => $data['role'] ?? $employee->role, 'department' => $data['department'] ?? $employee->department, 'branch_id' => array_key_exists('branchId', $data) ? $data['branchId'] : $employee->branch_id, 'department_id' => array_key_exists('departmentId', $data) ? $data['departmentId'] : $employee->department_id, 'status' => $data['status'] ?? $employee->status, 'availability_status' => $data['availabilityStatus'] ?? $employee->availability_status, 'max_active_conversations' => $data['maxActiveConversations'] ?? $employee->max_active_conversations]);
        $audit->record($request, 'employee.updated', 'user', $employee, $data);

        return ['ok' => true, 'employee' => $this->row($employee->fresh(['company', 'branch', 'departmentRecord']))];
    }

    public function destroy(Request $request, User $employee, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($employee->company_id), 403);
        abort_if($employee->is($request->user()), 409, 'لا يمكنك حذف حسابك الحالي');
        abort_if($employee->is_super_admin, 409, 'لا يمكن حذف حساب المدير العام');
        $audit->record($request, 'employee.deleted', 'user', $employee);
        $employee->delete();

        return ['ok' => true];
    }

    private function row(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'companyId' => $u->company_id, 'companyName' => $u->company?->name, 'branchId' => $u->branch_id, 'branchName' => $u->branch?->name, 'departmentId' => $u->department_id, 'departmentName' => $u->departmentRecord?->name, 'role' => $u->role, 'department' => $u->department, 'status' => $u->status, 'availabilityStatus' => $u->availability_status, 'maxActiveConversations' => $u->max_active_conversations, 'activeConversations' => $u->assignedConversations()->whereNotIn('status', ['resolved', 'closed'])->count(), 'lastSeenAt' => $u->last_seen_at?->toIso8601String(), 'lastLoginAt' => $u->last_login_at?->toIso8601String(), 'permissions' => $u->permissionList()];
    }
}
