<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\CaregiverAuditLog;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * GET /api/software/v1/champs-login/{caregiver}: the CHAMPS agents ask for ONE caregiver's MiLogin login at a time,
 * instead of keeping every caregiver's password in a second copy (an AWS secret) that goes stale.
 *
 * Narrower than the normal read API: needs the separate `agent-api:credentials` ability, only serves caregivers of the
 * token's organization who are still on staff and have BOTH a user ID and a password, is never cached, has its own
 * low rate limit, and every request is written to the caregiver's Audit Trail (that it happened — never the password).
 */
class AgentChampsLoginController extends Controller
{
    private const LEFT = '/terminat|inactive|resign|separat|former/i';

    public function show(Request $request, int $caregiver): JsonResponse
    {
        $user = $request->user();

        if (! $user->tokenCan(EnsureAgentApiAccess::ABILITY_CREDENTIALS)) {
            return $this->reply(['message' => 'Token is missing the '.EnsureAgentApiAccess::ABILITY_CREDENTIALS.' ability.'], 403);
        }

        $employee = Employee::withoutGlobalScopes()
            ->where('organization_id', $user->organization_id)
            ->whereKey($caregiver)
            ->first();

        $username = trim((string) ($employee?->milogin_user_id ?: $employee?->champs_username));
        $password = (string) $employee?->milogin_password;

        if (! $employee || preg_match(self::LEFT, (string) $employee->status) || $username === '' || $password === '') {
            return $this->reply(['message' => 'No CHAMPS login on file for this caregiver.'], 404);
        }

        CaregiverAuditLog::create([
            'organization_id' => $employee->organization_id,
            'employee_id' => $employee->id,
            'actor_name' => 'SSHC Agent',
            'actor_role' => 'AI',
            'actor_type' => 'agent',
            'action' => 'Credential used',
            'entity' => 'Access › CHAMPS / MILogin login',
            'detail' => 'The CHAMPS agent fetched this login to sign in (password not recorded).',
            'source' => 'Agent API',
            'occurred_at' => now(),
        ]);
        Log::info('agent_api.champs_login', ['user_id' => $user->id, 'employee_id' => $employee->id, 'ip' => $request->ip()]);

        return $this->reply([
            'user' => $username,
            'password' => $password,
            // The full SSN is not stored in the app (last 4 only), so it is never served here.
            'email' => strtolower(trim((string) $employee->email)) ?: null,
        ]);
    }

    private function reply(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
