<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || $request->user()->status !== 'active') {
            auth()->logout();

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'error' => 'الحساب غير نشط'], 403)
                : redirect()->route('login')->withErrors(['email' => 'الحساب غير نشط']);
        }

        return $next($request);
    }
}
