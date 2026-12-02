<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang dinonaktifkan Super Admin langsung keluar di request berikutnya.
 *
 * BetaAccessService hanya bisa menghapus baris sesi bila SESSION_DRIVER=database; produksi memakai driver
 * file, jadi sesi yang sudah terbuka harus diputus di sini (berlaku untuk driver apa pun). Login akun
 * nonaktif sudah ditolak LoginRequest, jadi tidak ada putaran redirect.
 */
class LogoutDeactivatedAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        if ($user !== null && $user->beta_status === User::BETA_INACTIVE && ! $user->isSuperAdmin()) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new AuthenticationException('Akun ini sedang dinonaktifkan.', ['web']);
        }

        return $next($request);
    }
}
