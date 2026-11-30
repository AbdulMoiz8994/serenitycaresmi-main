<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateEsignApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = $this->extractKey($request);

        if ($raw === null || $raw === '') {
            return response()->json([
                'ok' => false,
                'error' => 'unauthenticated',
                'message' => 'Missing API key. Send Authorization: Bearer <key> or X-Api-Key.',
            ], 401);
        }

        $apiKey = ApiKey::query()->where('key', $raw)->first();

        if (! $apiKey || ! $apiKey->isEsignPartnerKey()) {
            return response()->json([
                'ok' => false,
                'error' => 'unauthenticated',
                'message' => 'Invalid or unauthorized e-sign API key.',
            ], 401);
        }

        $apiKey->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('esign_api_key', $apiKey);
        $request->attributes->set('esign_organization_id', (int) $apiKey->organization_id);

        return $next($request);
    }

    private function extractKey(Request $request): ?string
    {
        $header = $request->header('X-Api-Key');
        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        $auth = $request->header('Authorization');
        if (is_string($auth) && preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m)) {
            return $m[1];
        }

        return null;
    }
}
