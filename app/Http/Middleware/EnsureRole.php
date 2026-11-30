<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        abort_unless(
            $request->user() && in_array($request->user()->peran, $peran, true),
            Response::HTTP_FORBIDDEN
        );

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
