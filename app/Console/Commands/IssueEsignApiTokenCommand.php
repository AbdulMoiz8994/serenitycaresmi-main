<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Services\EsignApiKeyService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class IssueEsignApiTokenCommand extends Command
{
    protected $signature = 'esign-api:token
        {organization : Organization id the partner key is scoped to}
        {--name=Partner e-sign : Label stored on the api_keys row}
        {--revoke= : Revoke an existing e-sign key by id}';

    protected $description = 'Issue (or revoke) an org-scoped API key for /api/esign/v1 partners';

    public function handle(EsignApiKeyService $esignKeys): int
    {
        if ($revokeId = $this->option('revoke')) {
            $key = ApiKey::query()
                ->whereKey((int) $revokeId)
                ->where('organization_id', (int) $this->argument('organization'))
                ->first();

            if (! $key) {
                $this->error('E-sign API key not found for that organization.');

                return self::FAILURE;
            }

            $key->delete();
            $this->info('E-sign API key revoked.');

            return self::SUCCESS;
        }

        $orgId = (int) $this->argument('organization');

        try {
            $issued = $esignKeys->issue($orgId, (string) $this->option('name'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("E-sign API key #{$issued['api_key']->id} for organization {$orgId} (shown once — store securely):");
        $this->line($issued['plain']);

        return self::SUCCESS;
    }
}
