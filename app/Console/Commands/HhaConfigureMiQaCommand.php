<?php

namespace App\Console\Commands;

use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use App\Services\IntegrationConfigService;
use Database\Seeders\HhaMiTestPatientsSeeder;
use Illuminate\Console\Command;

/**
 * Loads Serenity MI HHAX QA settings into the credential vault from env/config.
 * Secrets stay in .env / vault — never hard-coded in this command.
 */
class HhaConfigureMiQaCommand extends Command
{
    protected $signature = 'hha:configure-mi-qa
        {--seed-patients : Also seed HHAX dummy patients from the MI QA EDI export}
        {--force : Overwrite existing vault client id / secret when env values are set}';

    protected $description = 'Configure HHAeXchange MI QA vault (implementation + Serenity tax/payer) from HHA_* env';

    public function handle(CredentialVaultService $vault, IntegrationConfigService $config): int
    {
        $clientId = (string) (config('hha.client_id') ?: env('HHA_CLIENT_ID', ''));
        $clientSecret = (string) (config('hha.client_secret') ?: env('HHA_CLIENT_SECRET', ''));

        if ($clientId === '' || $clientSecret === '') {
            $this->error('Set HHA_CLIENT_ID and HHA_CLIENT_SECRET in .env first (from Serenity MI_API_Credentials.docx).');

            return self::FAILURE;
        }

        $existing = $vault->get(IntegrationCredential::KEY_HHA);
        $hasSecrets = filled($existing?->api_key) || filled($existing?->metadata['client_id'] ?? null);

        if ($hasSecrets && ! $this->option('force')) {
            $this->warn('HHA vault already has credentials. Re-run with --force to replace from .env.');
        }

        $metadata = [
            'environment' => 'implementation',
            'api_url' => 'https://implementation.hhaexchange.com',
            'token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
            'scope' => (string) (config('hha.scope') ?: 'write:aggregator'),
            'attestation_status' => (string) (config('hha.attestation_status') ?: 'pending'),
            'provider_tax_id' => (string) (config('hha.provider_tax_id') ?: env('HHA_PROVIDER_TAX_ID', '393517913')),
            'payer_id' => (string) (config('hha.payer_id') ?: env('HHA_PAYER_ID', 'MI73')),
        ];

        if ($officeNpi = (string) (config('hha.office_npi') ?: env('HHA_OFFICE_NPI', ''))) {
            $metadata['office_npi'] = $officeNpi;
        }

        if (! $hasSecrets || $this->option('force')) {
            $metadata['client_id'] = $clientId;
            $metadata['client_secret'] = $clientSecret;
        }

        $vault->upsert(IntegrationCredential::KEY_HHA, [
            'metadata' => $metadata,
        ]);

        $config->hydrateRuntimeConfig();

        $this->info('HHA MI QA vault configured.');
        $this->line('  environment: implementation');
        $this->line('  payer_id: '.config('hha.payer_id'));
        $this->line('  provider_tax_id: '.config('hha.provider_tax_id'));
        $this->line('  attestation: '.config('hha.attestation_status'));
        $this->line('  client_id: '.(filled(config('hha.client_id')) ? 'set' : 'missing'));
        $this->line('  office_npi: '.(config('hha.office_npi') ?: '(not set — ask client)'));

        if ($this->option('seed-patients')) {
            $this->call('db:seed', ['--class' => HhaMiTestPatientsSeeder::class, '--no-interaction' => true]);
        }

        $this->newLine();
        $this->line('Next: php artisan hha:phase1-test 1-001');

        return self::SUCCESS;
    }
}
