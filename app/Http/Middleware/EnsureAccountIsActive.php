<?php

namespace App\Http\Middleware;

use Closure;
use App\Support\PasswordSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAktif()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi berakhir atau akun tidak aktif. Silakan masuk kembali.',
            ]);
        }

        // Sesi sebelum pembaruan harus login ulang sekali. Setelah reset, hanya
        // sesi milik pengguna yang hash kata sandinya berubah yang ditolak.
        $marker = $request->session()->get(PasswordSession::KEY);
        if (! is_string($marker) || ! hash_equals(PasswordSession::fingerprint($request->user()), $marker)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson() || $request->is('api', 'api/*')) {
                throw new AuthenticationException('Sesi telah berakhir. Silakan masuk kembali.');
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi telah berakhir atau kata sandi diperbarui. Silakan masuk kembali.',
            ]);
        }

        return $next($request);
    }
}
