<?php

namespace App\Services\AgentApi;

use App\Models\AgentAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Write side of the agent software API. Every orchestrator write is recorded in `agent_actions`
 * (the audit trail), then AgentActionApplier decides what, if anything, it does in the app.
 */
class AgentWriteService
{
    public function __construct(private readonly AgentActionApplier $applier) {}

    /**
     * @param  array<string,mixed>  $fields
     * @return array{action:AgentAction,duplicate:bool}
     */
    public function record(User $user, string $table, string $key, array $fields, ?string $ip = null): array
    {
        // The agent code travels beside the fields; keep it as its own column, not as data.
        $agent = isset($fields['agent']) && is_scalar($fields['agent']) ? mb_substr((string) $fields['agent'], 0, 40) : null;
        unset($fields['agent']);

        $fields = $this->redact($fields);
        $hash = hash('sha256', $user->organization_id.'|'.$table.'|'.$key.'|'.json_encode($this->sorted($fields)));

        // The same write twice (the orchestrator re-runs sweeps) is accepted but recorded once.
        $existing = AgentAction::query()
            ->where('organization_id', $user->organization_id)
            ->where('idempotency_hash', $hash)
            ->first();
        if ($existing) {
            return ['action' => $existing, 'duplicate' => true];
        }

        $action = DB::transaction(function () use ($user, $table, $key, $fields, $hash, $ip, $agent) {
            $action = AgentAction::create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'agent' => $agent,
                'table_name' => $table,
                'record_key' => $key,
                'outcome' => AgentAction::OUTCOME_RECORDED,
                'fields' => $fields,
                'idempotency_hash' => $hash,
                'ip' => $ip,
            ]);

            $this->applier->process($action, $user);

            return $action->fresh();
        });

        return ['action' => $action, 'duplicate' => false];
    }

    /** @param array<string,mixed> $fields */
    private function redact(array $fields): array
    {
        $pattern = config('agent_api.redact_fields');

        foreach ($fields as $name => $value) {
            if ($pattern && preg_match($pattern, (string) $name)) {
                $fields[$name] = '[redacted]';
            }
        }

        return $fields;
    }

    private function sorted(array $fields): array
    {
        ksort($fields);

        return $fields;
    }
}
