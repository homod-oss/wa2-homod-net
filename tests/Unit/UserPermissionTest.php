<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserPermissionTest extends TestCase
{
    public function test_role_permissions_are_separated(): void
    {
        $support = new User(['role' => 'customer_service']);
        $sales = new User(['role' => 'sales']);
        $admin = new User(['role' => 'admin']);
        $this->assertTrue($support->hasPermission('tickets:write'));
        $this->assertFalse($support->hasPermission('leads:write'));
        $this->assertTrue($sales->hasPermission('leads:write'));
        $this->assertFalse($sales->hasPermission('employees:manage'));
        $this->assertTrue($admin->hasPermission('anything:future'));
    }

    public function test_report_sections_are_role_scoped(): void
    {
        $this->assertSame(['support'], (new User(['role' => 'customer_service']))->allowedReportSections());
        $this->assertSame(['sales', 'marketing', 'opportunities', 'quotes', 'orders'], (new User(['role' => 'sales']))->allowedReportSections());
    }
}
