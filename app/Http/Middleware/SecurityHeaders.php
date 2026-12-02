<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk semua respons Laravel (file statis di public/ tidak lewat sini).
 *
 * - X-Frame-Options: dashboard tidak bisa dipasang di iframe situs lain (clickjacking tombol "Reset antrean").
 *   Overlay OBS (/o/*, /api/overlay/*) dikecualikan: isinya hanya tampilan baca-saja dan bisa saja dipasang
 *   streamer di tool siaran berbasis web.
 * - HSTS hanya di produksi dengan APP_URL https, supaya pengembangan lokal lewat http tidak terkunci.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Jangan umumkan versi PHP (expose_php di shared hosting tidak bisa diubah dari aplikasi).
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        $this->default($response, 'X-Content-Type-Options', 'nosniff');
        $this->default($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');

        if (! $request->is('o/*', 'api/overlay/*')) {
            $this->default($response, 'X-Frame-Options', 'SAMEORIGIN');
        }

        if (app()->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            $this->default($response, 'Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    /** Pasang header hanya bila respons belum menentukannya sendiri. */
    private function default(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }
}
