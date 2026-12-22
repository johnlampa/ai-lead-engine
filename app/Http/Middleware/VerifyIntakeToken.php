<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyIntakeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('leads.intake_token');

        // An unset token must lock the API, not open it.
        abort_if($expected === '' || ! hash_equals($expected, (string) $request->bearerToken()), 401, 'Invalid token.');

        return $next($request);
    }
}
