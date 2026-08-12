<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CreateDatabaseBackup;
use App\Models\BackupRun;
use App\Services\AuditService;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class SecurityController extends Controller
{
    public function index(Request $r)
    {
        return ['ok' => true, 'twoFactorEnabled' => $r->user()->two_factor_enabled, 'backups' => BackupRun::query()->latest()->limit(50)->get()->map(fn ($b) => ['id' => $b->id, 'scope' => $b->scope, 'status' => $b->status, 'sizeBytes' => $b->size_bytes, 'sha256' => $b->sha256, 'completedAt' => $b->completed_at?->toIso8601String(), 'createdAt' => $b->created_at?->toIso8601String()]), 'policy' => ['sessionMinutes' => (int) config('session.lifetime'), 'encryptedSecrets' => true, 'privateFiles' => true, 'exportPermission' => 'reports:read']];
    }

    public function backup(Request $r, AuditService $audit)
    {
        $b = BackupRun::query()->create(['requested_by' => $r->user()->id, 'scope' => 'database', 'status' => 'pending']);
        CreateDatabaseBackup::dispatch($b->id);
        $audit->record($r, 'backup.requested', 'backup_run', $b);

        return response()->json(['ok' => true, 'backup' => $b], 202);
    }

    public function download(Request $r, BackupRun $backup, AuditService $audit)
    {
        abort_unless($backup->status === 'completed' && $backup->path, 404);
        $audit->record($r, 'backup.downloaded', 'backup_run', $backup);
        $sql = Crypt::decryptString(Storage::disk($backup->disk)->get($backup->path));

        return response($sql, 200, ['Content-Type' => 'application/sql', 'Content-Disposition' => 'attachment; filename="database-backup-'.$backup->created_at->format('Ymd-His').'.sql"']);
    }

    public function beginTwoFactor(Request $r, TotpService $totp, AuditService $audit)
    {
        $d = $r->validate(['password' => 'required|string']);
        abort_unless(Hash::check($d['password'], $r->user()->password), 422, 'كلمة المرور غير صحيحة');
        $secret = $totp->secret();
        $r->user()->update(['two_factor_secret' => $secret, 'two_factor_enabled' => false, 'two_factor_confirmed_at' => null]);
        $audit->record($r, 'security.two_factor_started', 'user', $r->user());

        return ['ok' => true, 'secret' => $secret, 'otpauthUri' => $totp->uri($secret, $r->user()->email)];
    }

    public function confirmTwoFactor(Request $r, TotpService $totp, AuditService $audit)
    {
        $d = $r->validate(['code' => 'required|string|size:6']);
        abort_unless($r->user()->two_factor_secret && $totp->verify($r->user()->two_factor_secret, $d['code']), 422, 'رمز المصادقة غير صحيح');
        $r->user()->update(['two_factor_enabled' => true, 'two_factor_confirmed_at' => now()]);
        $audit->record($r, 'security.two_factor_enabled', 'user', $r->user());

        return ['ok' => true, 'twoFactorEnabled' => true];
    }

    public function disableTwoFactor(Request $r, AuditService $audit)
    {
        $d = $r->validate(['password' => 'required|string']);
        abort_unless(Hash::check($d['password'], $r->user()->password), 422, 'كلمة المرور غير صحيحة');
        $r->user()->update(['two_factor_enabled' => false, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        $audit->record($r, 'security.two_factor_disabled', 'user', $r->user());

        return ['ok' => true, 'twoFactorEnabled' => false];
    }
}
