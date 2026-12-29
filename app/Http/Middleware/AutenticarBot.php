<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AutenticarBot
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.bot.token');

        abort_if($token === '' || ! hash_equals($token, (string) $request->header('X-Bot-Token')), 401, 'Token do robô inválido.');

        return $next($request);
    }
}
