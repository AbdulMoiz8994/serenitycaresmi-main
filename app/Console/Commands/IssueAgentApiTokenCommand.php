<?php

namespace App\Console\Commands;

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class IssueAgentApiTokenCommand extends Command
{
    protected $signature = 'agent-api:token
        {--org= : Organization id the orchestrator may read (required when more than one exists)}
        {--write : Also allow write-back (agent-api:write); default is read-only}
        {--credentials : Also allow fetching one caregiver CHAMPS login at a time (agent-api:credentials, audited)}
        {--identity : Also allow fetching one caregiver\'s name, date of birth and gender at a time, for the ICHAT agent (agent-api:identity, audited)}
        {--revoke : Revoke the orchestrator token instead of issuing one}';

    protected $description = 'Issue (or revoke) the bearer token the SSHC agent orchestrator uses as SOFTWARE_API_KEY';

    private const EMAIL = 'orchestrator@agents.serenitycaresmi.internal';

    private const TOKEN_NAME = 'orchestrator-api';

    public function handle(): int
    {
        $user = User::query()->where('email', self::EMAIL)->first();

        if ($this->option('revoke')) {
            $user?->tokens()->where('name', self::TOKEN_NAME)->delete();
            $this->info('Orchestrator token revoked.');

            return self::SUCCESS;
        }

        $orgId = $this->option('org') ? (int) $this->option('org') : null;
        if (! $orgId) {
            $orgs = Organization::query()->pluck('id');
            if ($orgs->count() !== 1) {
                $this->error('Pass --org=<id> (found '.$orgs->count().' organizations).');

                return self::FAILURE;
            }
            $orgId = (int) $orgs->first();
        }

        if (! Organization::query()->whereKey($orgId)->exists()) {
            $this->error("Organization {$orgId} does not exist.");

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'SSHC Agent Orchestrator',
                'role' => User::ROLE_AI_AGENT,
                'organization_id' => $orgId,
                'is_active' => true,
                'password' => Hash::make(Str::random(48)),
            ],
        );

        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $abilities = [EnsureAgentApiAccess::ABILITY_READ];
        if ($this->option('write')) {
            $abilities[] = EnsureAgentApiAccess::ABILITY_WRITE;
        }
        if ($this->option('credentials')) {
            $abilities[] = EnsureAgentApiAccess::ABILITY_CREDENTIALS;
        }
        if ($this->option('identity')) {
            $abilities[] = EnsureAgentApiAccess::ABILITY_IDENTITY;
        }
        $token = $user->createToken(self::TOKEN_NAME, $abilities)->plainTextToken;

        $this->info("Token for organization {$orgId} (shown once — store it as SOFTWARE_API_KEY in AWS Secrets Manager sshc/runtime):");
        $this->line($token);

        return self::SUCCESS;
    }
}
