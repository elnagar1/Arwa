<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For routes where signing in is optional: an expired session must not pass silently as a visitor. */
class RejectInvalidToken
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->bearerToken() && !$request->user('sanctum'), 401);

        return $next($request);
    }
}
