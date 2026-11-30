<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileWorker
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()->role === 'OPERADOR'
            && $request->user()->currentAccessToken() instanceof PersonalAccessToken
            && $request->user()->tokenCan('mobile:worker'),
            403,
            'Esta aplicación está disponible para trabajadores. Administración utiliza la web.',
        );

        return $next($request)->header('Cache-Control', 'private, no-store');
    }
}
