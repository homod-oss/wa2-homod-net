<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request, TotpService $totp)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'two_factor_code' => ['nullable', 'string', 'size:6']]);
        $code = $credentials['two_factor_code'] ?? null;
        unset($credentials['two_factor_code']);
        $candidate = User::query()->where('email', $credentials['email'])->first();
        if ($candidate?->two_factor_enabled && (! is_string($code) || ! $candidate->two_factor_secret || ! $totp->verify($candidate->two_factor_secret, $code))) {
            return back()->withErrors(['two_factor_code' => 'رمز المصادقة الثنائية غير صحيح'])->onlyInput('email');
        }
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'بيانات الدخول غير صحيحة'])->onlyInput('email');
        }
        $request->session()->regenerate();
        if ($request->user()->status !== 'active') {
            Auth::logout();

            return back()->withErrors(['email' => 'الحساب غير نشط']);
        }
        $request->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended('/admin');
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
