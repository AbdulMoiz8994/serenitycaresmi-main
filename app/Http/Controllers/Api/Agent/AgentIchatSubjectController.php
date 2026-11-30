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
 * GET /api/software/v1/ichat-subject/{caregiver}: the ICHAT agent asks for ONE caregiver's legal name, date of birth and
 * gender at a time, to fill the State's Background Search form. The normal read tables never carry a date of birth.
 *
 * Narrower than the normal read API: needs the separate `agent-api:identity` ability, only serves caregivers of the
 * token's organization who are still on staff and have a date of birth, is never cached, has its own low rate limit,
 * and every request is written to the caregiver's Audit Trail (that it happened — never the date of birth).
 * Race is not stored in this app, so it is not served; the agent leaves a search "not ready" instead of guessing it.
 */
class AgentIchatSubjectController extends Controller
{
    private const LEFT = '/terminat|inactive|resign|separat|former/i';

    public function show(Request $request, int $caregiver): JsonResponse
    {
        $user = $request->user();

        if (! $user->tokenCan(EnsureAgentApiAccess::ABILITY_IDENTITY)) {
            return $this->reply(['message' => 'Token is missing the '.EnsureAgentApiAccess::ABILITY_IDENTITY.' ability.'], 403);
        }

        $employee = Employee::withoutGlobalScopes()
            ->where('organization_id', $user->organization_id)
            ->where('position', 'Caregiver')
            ->whereKey($caregiver)
            ->first();

        if (! $employee || preg_match(self::LEFT, (string) $employee->status) || ! $employee->date_of_birth
            || trim((string) $employee->first_name) === '' || trim((string) $employee->last_name) === '') {
            return $this->reply(['message' => 'No name and date of birth on file for this caregiver.'], 404);
        }

        CaregiverAuditLog::create([
            'organization_id' => $employee->organization_id,
            'employee_id' => $employee->id,
            'actor_name' => 'SSHC Agent',
            'actor_role' => 'AI',
            'actor_type' => 'agent',
            'action' => 'Identity used',
            'entity' => 'Profile › name, date of birth, gender',
            'detail' => 'The ICHAT agent fetched these to fill a background search (date of birth not recorded).',
            'source' => 'Agent API',
            'occurred_at' => now(),
        ]);
        Log::info('agent_api.ichat_subject', ['user_id' => $user->id, 'employee_id' => $employee->id, 'ip' => $request->ip()]);

        return $this->reply([
            'caregiver_id' => $employee->id,
            'first_name' => trim((string) $employee->first_name),
            'last_name' => trim((string) $employee->last_name),
            'dob' => $employee->date_of_birth->toDateString(),
            'gender' => trim((string) $employee->gender) ?: null,
        ]);
    }

    private function reply(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
