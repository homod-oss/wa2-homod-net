<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasUuids, Notifiable;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    public const ROLE_PERMISSIONS = [
        'admin' => ['*'],
        'manager' => ['dashboard:read', 'bookings:read', 'bookings:write', 'messages:read', 'messages:send', 'reports:read', 'leads:read', 'leads:write', 'customers:read', 'tickets:read', 'tickets:write', 'csat:read', 'knowledge:read', 'knowledge:write', 'knowledge:approve', 'assistant:manage', 'integrations:manage', 'marketing:read', 'marketing:send', 'products:write', 'employees:manage', 'partners:read', 'partners:write', 'files:read', 'files:write'],
        'customer_service' => ['dashboard:read', 'bookings:read', 'messages:read', 'messages:send', 'customers:read', 'tickets:read', 'tickets:write', 'csat:read', 'reports:read', 'files:read'],
        'sales' => ['dashboard:read', 'bookings:read', 'messages:read', 'messages:send', 'leads:read', 'leads:write', 'customers:read', 'reports:read', 'marketing:read', 'marketing:send'],
        'operations' => ['dashboard:read', 'bookings:read', 'bookings:write', 'customers:read', 'tickets:read', 'tickets:write', 'files:read', 'files:write'],
        'analyst' => ['dashboard:read', 'reports:read', 'leads:read', 'csat:read', 'knowledge:read', 'partners:read'],
        'knowledge_editor' => ['dashboard:read', 'knowledge:read', 'knowledge:write'],
        'marketing' => ['dashboard:read', 'reports:read', 'marketing:read', 'marketing:send'],
    ];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'permissions' => 'array', 'last_login_at' => 'datetime', 'last_seen_at' => 'datetime', 'last_assigned_at' => 'datetime', 'two_factor_confirmed_at' => 'datetime', 'is_super_admin' => 'boolean', 'two_factor_enabled' => 'boolean', 'two_factor_secret' => 'encrypted'];
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function departmentRecord()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function assignedConversations()
    {
        return $this->hasMany(Conversation::class, 'assigned_user_id');
    }

    public function canAccessCompany(?string $companyId): bool
    {
        return $this->is_super_admin || ($companyId !== null && $this->company_id === $companyId);
    }

    public function permissionList(): array
    {
        $base = is_array($this->permissions) ? $this->permissions : (self::ROLE_PERMISSIONS[$this->role] ?? []);
        $suite = match ($this->role) {
            'admin' => ['*'],
            'manager' => ['automation:manage', 'templates:manage', 'campaigns:manage', 'alerts:read', 'security:manage', 'customers:write', 'sales:manage', 'finance:manage', 'approvals:decide'],
            'sales' => ['templates:manage', 'campaigns:manage', 'customers:write', 'sales:manage'],
            'marketing' => ['templates:manage', 'campaigns:manage', 'customers:write'],
            'customer_service' => ['alerts:read', 'customers:write'],
            default => [],
        };

        return array_values(array_unique(array_merge($base, $suite)));
    }

    public function hasPermission(string $permission): bool
    {
        $permissions = $this->permissionList();

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public function allowedReportSections(): array
    {
        return match ($this->role) {
            'admin', 'manager', 'analyst' => ['all', 'bookings', 'customers', 'whatsapp', 'support', 'sales', 'marketing', 'companies', 'employees', 'branches', 'departments', 'files', 'templates', 'automation', 'campaigns', 'alerts', 'audit', 'opportunities', 'quotes', 'orders', 'invoices', 'approvals', 'integrations'],
            'customer_service' => ['support'],
            'sales' => ['sales', 'marketing', 'opportunities', 'quotes', 'orders'],
            'marketing' => ['marketing'],
            default => [],
        };
    }

    public function canAccessAssigned(?string $assignedUserId, ?string $department): bool
    {
        if (in_array($this->role, ['admin', 'manager', 'analyst'], true)) {
            return true;
        }

        return $assignedUserId === $this->id || ($assignedUserId === null && $department === $this->department);
    }
}
