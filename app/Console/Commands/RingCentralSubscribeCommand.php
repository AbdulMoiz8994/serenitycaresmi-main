<?php

namespace App\Console\Commands;

use App\Services\Integrations\RingCentralClient;
use Illuminate\Console\Command;

/**
 * Keeps one RingCentral push (webhook) subscription alive so texts, faxes,
 * voicemail and call activity reach the Communications screen in seconds
 * instead of waiting for the poll. Safe to run any number of times: it renews
 * the subscription that already points at our webhook, or creates one.
 */
class RingCentralSubscribeCommand extends Command
{
    protected $signature = 'ringcentral:subscribe {--status : Only show the current subscription, change nothing}';

    protected $description = 'Create or renew the RingCentral webhook subscription for inbound texts, faxes, voicemail and calls';

    /** Message-store changes (SMS / fax / voicemail) and call-state changes (used to catch missed calls). */
    public const EVENT_FILTERS = [
        '/restapi/v1.0/account/~/extension/~/message-store',
        '/restapi/v1.0/account/~/extension/~/presence?detailedTelephonyState=true',
    ];

    public function handle(RingCentralClient $ringCentral): int
    {
        if (! $ringCentral->isConfigured()) {
            $this->error('RingCentral is not configured. Add the client ID, secret and JWT in Global Settings → Credential Vault.');

            return self::FAILURE;
        }

        $address = route('webhooks.ringcentral');
        $existing = collect($ringCentral->listSubscriptions())
            ->first(fn (array $sub) => ($sub['deliveryMode']['address'] ?? null) === $address
                && strcasecmp((string) ($sub['status'] ?? ''), 'Active') === 0);

        if ($this->option('status')) {
            $this->line($existing
                ? "Active subscription {$existing['id']} → {$address} (expires {$existing['expirationTime']})"
                : "No active subscription for {$address}.");

            return self::SUCCESS;
        }

        if ($existing) {
            $result = $ringCentral->renewSubscription((string) $existing['id']);

            if ($result['success']) {
                $this->info("Renewed subscription {$existing['id']} (expires {$result['expires_at']}).");

                return self::SUCCESS;
            }

            $this->warn('Renew failed ('.$result['failure_reason'].') — creating a new subscription.');
        }

        $secret = (string) config('communications.inbound.webhook_secret');

        if ($secret === '') {
            $this->error('COMMUNICATIONS_WEBHOOK_SECRET is not set. Set a long random value in the server .env first — RingCentral sends it back on every delivery so the endpoint can reject forged calls.');

            return self::FAILURE;
        }

        $created = $ringCentral->createWebhookSubscription($address, $secret, self::EVENT_FILTERS);

        if (! $created['success']) {
            $this->error('Could not create the subscription: '.$created['failure_reason']);
            $this->line('If this mentions a permission, enable "WebhookSubscriptions" on the RingCentral app, generate a new JWT and update the Credential Vault.');

            return self::FAILURE;
        }

        $this->info("Created subscription {$created['id']} → {$address} (expires {$created['expires_at']}).");

        return self::SUCCESS;
    }
}
