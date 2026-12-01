<?php

namespace App\Http\Middleware;

use App\Models\Pengguna;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        abort_unless(
            $request->user() && in_array($request->user()->peran, $peran, true),
            Response::HTTP_FORBIDDEN
        );

        $guard = Auth::guard('web');
        $session = $request->session();
        if ($session->has($guard->getName()) || $guard->viaRemember()) {
            $user = $request->user();
            $token = $session->get('active_login_token');
            if (! is_string($token) || $token !== $user->active_login_token || ! $user->active_login_expires_at?->isFuture()) {
                $guard->logoutCurrentDevice();
                $session->invalidate();
                $session->regenerateToken();

                $message = 'Sesi login sudah berakhir. Silakan masuk kembali.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED)
                    : redirect()->route('login')->withErrors(['username' => $message]);
            }

            $expires = now()->addMinutes((int) config('session.lifetime'));
            if ($user->active_login_expires_at->lt($expires->copy()->subMinute())) {
                Pengguna::query()->whereKey($user->id)->where('active_login_token', $token)
                    ->update(['active_login_expires_at' => $expires]);
            }
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
