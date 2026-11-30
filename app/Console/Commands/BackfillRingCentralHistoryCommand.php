<?php

namespace App\Console\Commands;

use App\Models\Communication;
use App\Services\Communication\CommunicationInboundService;
use App\Services\Integrations\RingCentralClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * One-off (safe to repeat) import of older RingCentral texts, voicemail, faxes and missed calls, so the Messages
 * screen can show history behind its date filter. Items keep their real RingCentral date; anything older than
 * `inbox.history_days` is filed as Addressed (no tasks, no urgent flags, no AI calls).
 */
class BackfillRingCentralHistoryCommand extends Command
{
    protected $signature = 'communications:backfill-ringcentral
        {--since= : First day to import, YYYY-MM-DD (required)}
        {--until= : Last day to import (default: now)}
        {--with-content : Also download voicemail audio/transcripts and fax PDFs (many more requests)}
        {--repair-times : Also correct the date of items that were imported earlier and stamped with the import time}
        {--dry-run : Only count what would be imported}
        {--pause=2 : Seconds to wait between pages (RingCentral rate limits)}';

    protected $description = 'Import older RingCentral texts, voicemail, faxes and missed calls as history (original dates, filed as Addressed)';

    public function handle(CommunicationInboundService $inbound, RingCentralClient $rc): int
    {
        if (! $rc->isConfigured()) {
            $this->error('RingCentral is not configured (Credential Vault → RingCentral).');

            return self::FAILURE;
        }

        try {
            $since = Carbon::parse((string) $this->option('since'))->startOfDay();
            $until = $this->option('until') ? Carbon::parse((string) $this->option('until'))->endOfDay() : now();
        } catch (\Throwable) {
            $this->error('Pass --since=YYYY-MM-DD (and optionally --until=YYYY-MM-DD).');

            return self::FAILURE;
        }

        if (! $this->option('since') || $since->gte($until)) {
            $this->error('--since is required and must be before --until.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $options = [
            'history' => true,
            'content' => (bool) $this->option('with-content'),
            'repair' => (bool) $this->option('repair-times'),
            'cutoff_days' => (int) config('inbox.history_days', 7),
        ];
        $pause = max((int) $this->option('pause'), 0);

        $this->info('RingCentral history '.$since->toDateString().' → '.$until->toDateString().($dry ? ' (dry run — nothing is saved)' : ''));

        $sources = [
            'texts, voicemail and faxes' => [
                fn (int $page) => $rc->messageHistoryPage($since->toIso8601String(), $until->toIso8601String(), $page),
                fn (array $r) => $inbound->recordRingCentralMessage($r, $options),
                fn (array $r) => (string) ($r['id'] ?? ''),
            ],
            'calls' => [
                fn (int $page) => $rc->callHistoryPage($since->toIso8601String(), $until->toIso8601String(), $page),
                fn (array $r) => $inbound->recordRingCentralCall($r, $options),
                fn (array $r) => (string) ($r['id'] ?? $r['sessionId'] ?? ''),
            ],
        ];

        foreach ($sources as $label => [$fetch, $record, $idOf]) {
            $seen = 0;
            $added = 0;
            $page = 1;

            do {
                $result = $fetch($page);

                if ($result === null) {
                    $this->error("Stopped on {$label}, page {$page}: ".($rc->lastError() ?: 'RingCentral did not answer.').' Run the same command again to continue — finished items are skipped.');

                    return self::FAILURE;
                }

                foreach ($result['records'] as $row) {
                    $seen++;

                    if ($dry) {
                        $id = $idOf($row);
                        $added += ($id !== '' && ! Communication::query()->where('provider_message_id', $id)->exists()) ? 1 : 0;

                        continue;
                    }

                    if ($record($row)) {
                        $added++;
                    }

                    if ($options['content']) {
                        usleep(300_000);
                    }
                }

                $this->line("  {$label}: page {$page}".($result['has_more'] ? '' : "/{$result['total_pages']}")." — {$seen} seen, {$added} ".($dry ? 'would be new' : 'new'));
                $page++;
                // 500 pages × 100 = 50,000 items per source: a safety stop, never reached in practice.
                $more = ($page <= $result['total_pages'] || $result['has_more']) && $page <= 500;

                if ($more && $pause > 0) {
                    sleep($pause);
                }
            } while ($more);

            $this->info(ucfirst($label).': '.$seen.' found, '.$added.($dry ? ' would be imported.' : ' imported.'));
        }

        if (! $dry) {
            $this->info('Done. Open Messages — history shows under Addressed and behind the date filter.');
        }

        return self::SUCCESS;
    }
}
