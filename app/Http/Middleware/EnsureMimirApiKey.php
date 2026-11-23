<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureMimirApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedKey = config('services.mimir.api_key');
        if (! is_string($expectedKey) || strlen($expectedKey) < 32) {
            return response()->json(['message' => 'Mimir API nije podešen.'], 503);
        }

        $providedKey = $request->bearerToken();
        if (! is_string($providedKey) || ! hash_equals($expectedKey, $providedKey)) {
            $authorization = (string) $request->header('Authorization');
            Log::channel('mimir_stream')->warning('mimir_stream.unauthorized', [
                'ip' => $request->ip(),
                'authorization_present' => $request->hasHeader('Authorization'),
                'authorization_length' => strlen($authorization),
                'authorization_scheme' => match (true) {
                    trim($authorization) === '' => 'empty',
                    preg_match('/^\s*Bearer\b/i', $authorization) === 1 => 'bearer',
                    preg_match('/^\s*Basic\b/i', $authorization) === 1 => 'basic',
                    default => 'other',
                },
                'bearer_prefix_uses_space' => preg_match('/^\s*Bearer /i', $authorization) === 1,
                'bearer_token_length' => strlen((string) $providedKey),
                'bearer_token_is_hex' => preg_match('/^[a-f0-9]{64}$/i', (string) $providedKey) === 1,
                'key_matches_after_trim' => hash_equals($expectedKey, trim((string) $providedKey, " \t\n\r\0\x0B\"'")),
                'key_matches_without_bearer' => hash_equals($expectedKey, trim($authorization)),
                'x_api_key_present' => $request->hasHeader('X-API-Key'),
            ]);

            return response()->json(['message' => 'Nevažeći API ključ.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return $next($request);
    }
}
