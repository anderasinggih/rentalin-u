<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlacklistApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $corsHeaders = [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-Api-Key, Accept',
        ];

        if ($request->isMethod('OPTIONS')) {
            return response('', 204, $corsHeaders);
        }

        $expected = (string) config('services.blacklist.api_token', '');
        $provided = (string) ($request->bearerToken() ?: $request->header('X-Api-Key', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Token API Blacklist tidak valid.'], 401, $corsHeaders);
        }

        $response = $next($request);

        foreach ($corsHeaders as $k => $v) {
            $response->headers->set($k, $v);
        }

        return $response;
    }
}
