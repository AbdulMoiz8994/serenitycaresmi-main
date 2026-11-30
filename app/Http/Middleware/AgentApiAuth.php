<?php

namespace App\Http\Middleware;

use App\Models\AiAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the AI agent behind a Sanctum token (Staff & AI Agents →
 * agent → Regenerate API token). Refuses tokens that are not an agent's,
 * and agents that are paused or disabled.
 */
class AgentApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $agent = $user ? AiAgent::query()->where('user_id', $user->id)->first() : null;

        if (! $agent) {
            return response()->json([
                'ok' => false,
                'error' => 'not_an_agent',
                'message' => 'This token does not belong to an AI agent.',
            ], 403);
        }

        if (! $agent->is_enabled || $agent->is_paused) {
            return response()->json([
                'ok' => false,
                'error' => $agent->is_enabled ? 'agent_paused' : 'agent_disabled',
                'message' => 'This agent is '.($agent->is_enabled ? 'paused' : 'turned off').' in Valora. Turn it back on under Staff & AI Agents.',
            ], 423);
        }

        $request->attributes->set('ai_agent', $agent);

        return $next($request);
    }
}