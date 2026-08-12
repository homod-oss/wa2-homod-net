<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\ManagedFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_branch_and_department_for_own_company(): void
    {
        $company = Company::query()->where('code', 'sawaed')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $company->id, 'role' => 'manager']);
        $branch = $this->actingAs($manager)->postJson('/api/admin/branches', ['name' => 'فرع مكة', 'code' => 'makkah'])->assertCreated();
        $branchId = Branch::query()->where('code', 'makkah')->value('id');
        $this->actingAs($manager)->postJson('/api/admin/departments', ['name' => 'خدمة العملاء', 'code' => 'support', 'branchId' => $branchId])->assertCreated();
        $this->assertDatabaseHas('departments', ['company_id' => $company->id, 'branch_id' => $branchId]);
    }

    public function test_safe_file_is_stored_and_executable_is_rejected(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $company = Company::query()->where('code', 'sawaed')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $company->id, 'role' => 'manager']);
        $this->actingAs($manager)->post('/api/admin/files', ['title' => 'تقرير', 'file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')])->assertCreated();
        $stored = ManagedFile::query()->firstOrFail();
        Storage::disk('public')->assertExists($stored->path);
        $this->actingAs($manager)->post('/api/admin/files', ['file' => UploadedFile::fake()->create('danger.php', 1, 'application/x-php')])->assertStatus(422);
    }
}
