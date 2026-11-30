<?php

namespace App\Http\Middleware;

use App\Models\AiAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for /api/software/v1/*: only an active AI Agent user, inside an organization, holding a
 * token with `agent-api:read` (GET) or `agent-api:write` (POST). If the user is linked to a Staff → AI Agents record
 * that record must be enabled and not paused (the kill switch works on the API too).
 */
class EnsureAgentApiAccess
{
    public const ABILITY_READ = 'agent-api:read';

    public const ABILITY_WRITE = 'agent-api:write';

    /** Separate, narrower power: fetch ONE caregiver's CHAMPS login at a time (GET /software/v1/champs-login/{id}). */
    public const ABILITY_CREDENTIALS = 'agent-api:credentials';

    /** Separate, narrower power: fetch ONE caregiver's legal name, date of birth and gender (GET /software/v1/ichat-subject/{id}). */
    public const ABILITY_IDENTITY = 'agent-api:identity';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAiAgent() || ! $user->is_active || ! $user->organization_id) {
            return $this->deny('This endpoint is only available to AI agent accounts.');
        }

        $ability = $request->isMethodSafe() ? self::ABILITY_READ : self::ABILITY_WRITE;
        if (! $user->tokenCan($ability)) {
            return $this->deny("Token is missing the {$ability} ability.");
        }

        $agent = AiAgent::query()->where('user_id', $user->id)->first();
        if ($agent && ! $agent->isActive()) {
            return $this->deny('This agent is disabled or paused.');
        }

        return $next($request);
    }

    private function deny(string $message): Response
    {
        return response()->json(['message' => $message], 403);
    }
}
