<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ManagedFile;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class FileController extends Controller
{
    private const BLOCKED_EXTENSIONS = ['php', 'phtml', 'phar', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'msi', 'dll', 'so', 'js', 'mjs', 'html', 'htm', 'svg', 'jar', 'apk', 'app', 'scr', 'vbs', 'ps1'];

    public function index(Request $request)
    {
        $companyId = $request->user()->is_super_admin ? ($request->query('companyId') ?: $request->user()->company_id) : $request->user()->company_id;
        $query = ManagedFile::query()->with(['branch', 'department', 'uploader'])->where('company_id', $companyId);

        return ['ok' => true, 'files' => $query->latest()->limit(1000)->get()->map(fn ($f) => $this->row($f))];
    }

    public function store(Request $request, AuditService $audit)
    {
        $companyId = $request->user()->is_super_admin ? ($request->input('companyId') ?: $request->user()->company_id) : $request->user()->company_id;
        $data = $request->validate(['title' => ['nullable', 'string', 'max:200'], 'file' => ['required', 'file', 'max:102400'], 'branchId' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $companyId)], 'departmentId' => ['nullable', 'uuid', Rule::exists('departments', 'id')->where('company_id', $companyId)]]);
        $upload = $request->file('file');
        $extension = strtolower($upload->getClientOriginalExtension());
        abort_if(in_array($extension, self::BLOCKED_EXTENSIONS, true), 422, 'نوع الملف محظور لأسباب أمنية');
        $hash = hash_file('sha256', $upload->getRealPath());
        $path = $upload->store("company-files/{$companyId}/".now()->format('Y/m'));
        $file = ManagedFile::query()->create(['company_id' => $companyId, 'branch_id' => $data['branchId'] ?? null, 'department_id' => $data['departmentId'] ?? null, 'uploaded_by' => $request->user()->id, 'title' => ($data['title'] ?? null) ?: pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 'original_name' => $upload->getClientOriginalName(), 'disk' => config('filesystems.default'), 'path' => $path, 'mime_type' => $upload->getMimeType(), 'extension' => $extension, 'size_bytes' => $upload->getSize(), 'sha256' => $hash]);
        $audit->record($request, 'file.uploaded', 'managed_file', $file, ['name' => $file->original_name, 'size' => $file->size_bytes]);

        return response()->json(['ok' => true, 'file' => $this->row($file)], 201);
    }

    public function download(Request $request, ManagedFile $managedFile)
    {
        abort_unless($request->user()->canAccessCompany($managedFile->company_id), 403);
        abort_unless(Storage::disk($managedFile->disk)->exists($managedFile->path), 404, 'الملف غير موجود في التخزين');

        return Storage::disk($managedFile->disk)->download($managedFile->path, $managedFile->original_name, ['Content-Type' => $managedFile->mime_type ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Request $request, ManagedFile $managedFile, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($managedFile->company_id), 403);
        $audit->record($request, 'file.deleted', 'managed_file', $managedFile, ['name' => $managedFile->original_name]);
        Storage::disk($managedFile->disk)->delete($managedFile->path);
        $managedFile->delete();

        return ['ok' => true];
    }

    private function row(ManagedFile $f): array
    {
        return ['id' => $f->id, 'title' => $f->title, 'originalName' => $f->original_name, 'mimeType' => $f->mime_type, 'extension' => $f->extension, 'sizeBytes' => $f->size_bytes, 'sha256' => $f->sha256, 'branchName' => $f->branch?->name, 'departmentName' => $f->department?->name, 'uploadedBy' => $f->uploader?->name, 'createdAt' => $f->created_at?->toIso8601String(), 'downloadUrl' => "/api/admin/files/{$f->id}/download"];
    }
}
