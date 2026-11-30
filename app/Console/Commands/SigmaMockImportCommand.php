<?php

namespace App\Console\Commands;

use App\Models\BillingClaimAudit;
use App\Services\SigmaBulkImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Mock the Wednesday Sigma API import against a remittance CSV and write a
 * line-by-line inserted / not-inserted report (same matcher as /api/billing/sigma).
 */
class SigmaMockImportCommand extends Command
{
    protected $signature = 'billing:sigma-mock-import
                            {path : Absolute path to Sigma remittance CSV}
                            {--org= : Organization id (default: first DHS bill org)}
                            {--dry-run : Match only — do not post payments or create review rows}
                            {--apply : Post payments / create Couldn\'t match rows (default when not --dry-run)}
                            {--report= : Report directory (default storage/app/sigma-mock-reports)}';

    protected $description = 'Mock Wednesday Sigma remittance import from CSV and write a detailed insert report';

    public function handle(SigmaBulkImportService $importer): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->error('CSV not found: '.$path);

            return self::FAILURE;
        }

        if ($this->option('dry-run') && $this->option('apply')) {
            $this->error('Use either --dry-run or --apply, not both.');

            return self::FAILURE;
        }
        // Default = apply (insert), matching a live Wednesday API hit.
        $dryRun = (bool) $this->option('dry-run');

        $orgOpt = $this->option('org');
        $orgId = $orgOpt !== null && $orgOpt !== ''
            ? (int) $orgOpt
            : BillingClaimAudit::query()->withoutGlobalScopes()
                ->where('program_type', BillingClaimAudit::PROGRAM_DHS)
                ->value('organization_id');

        if (! $orgId) {
            $this->error('Could not resolve organization id. Pass --org=');

            return self::FAILURE;
        }

        $raw = $this->readCsv($path);
        if ($raw === []) {
            $this->error('No data rows in CSV.');

            return self::FAILURE;
        }

        $rows = array_map(fn (array $r) => $importer->normalizeRow($r), $raw);
        $this->info(($dryRun ? 'DRY-RUN' : 'APPLY').' · org #'.$orgId.' · '.count($rows).' lines');
        $this->line('Same path as POST /api/billing/sigma/import/lines');

        $result = $importer->importRowsDetailed($rows, (int) $orgId, 'mock-csv', 'sigma', $dryRun);
        $summary = $result['summary'];
        $lines = $result['lines'];

        $reportDir = $this->option('report') ?: storage_path('app/sigma-mock-reports');
        File::ensureDirectoryExists($reportDir);
        $stamp = now()->format('Ymd_His');
        $prefix = $dryRun ? 'dryrun' : 'apply';
        $csvPath = $reportDir.DIRECTORY_SEPARATOR."sigma_mock_{$prefix}_{$stamp}.csv";
        $jsonPath = $reportDir.DIRECTORY_SEPARATOR."sigma_mock_{$prefix}_{$stamp}.json";

        $this->writeLineCsv($csvPath, $lines);
        File::put($jsonPath, json_encode([
            'generated_at' => now()->toIso8601String(),
            'source_csv' => $path,
            'organization_id' => (int) $orgId,
            'dry_run' => $dryRun,
            'api_equivalent' => 'POST /api/billing/sigma/import/lines',
            'summary' => $summary,
            'counts' => $this->countStatuses($lines),
            'lines' => $lines,
        ], JSON_PRETTY_PRINT));

        $this->newLine();
        $this->info($summary['message']);
        foreach ($this->countStatuses($lines) as $status => $count) {
            $this->line(sprintf('  %-14s %d', $status, $count));
        }
        $this->newLine();
        $this->line('Report CSV:  '.$csvPath);
        $this->line('Report JSON: '.$jsonPath);

        $failedVerify = collect($lines)->filter(fn ($l) => ($l['verification']['ok'] ?? null) === false)->count();
        if ($failedVerify > 0) {
            $this->warn($failedVerify.' posted line(s) failed post-insert verification — see report.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function readCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        if ($fh === false) {
            return [];
        }
        $header = fgetcsv($fh);
        if (! is_array($header)) {
            fclose($fh);

            return [];
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        $idx = array_flip($header);
        $out = [];
        while (($r = fgetcsv($fh)) !== false) {
            if (! is_array($r) || count(array_filter($r, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $get = function (string $key) use ($idx, $r): ?string {
                if (! isset($idx[$key]) || ! array_key_exists($idx[$key], $r)) {
                    return null;
                }
                $v = trim((string) $r[$idx[$key]]);

                return $v === '' ? null : $v;
            };
            $out[] = [
                'document_id' => $get('document_id'),
                'check_eft_date' => $get('eft_date') ?? $get('check_eft_date'),
                'client_name' => $get('client_name') ?? $get('client'),
                'svc_start' => $get('svc_start'),
                'svc_end' => $get('svc_end'),
                'line_amount' => $get('line_amount') ?? $get('amount'),
                'invoice_number' => $get('invoice_number') ?? $get('claim'),
            ];
        }
        fclose($fh);

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    protected function writeLineCsv(string $path, array $lines): void
    {
        $fh = fopen($path, 'w');
        fputcsv($fh, [
            'line', 'status', 'inserted', 'cause', 'client', 'invoice_number', 'amount', 'period',
            'document_id', 'bill_id', 'bill_claim_number', 'bill_invoice_number', 'client_id',
            'match_reason', 'candidate_bill_ids', 'verify_ok', 'verify_billing_status',
            'verify_paid_amount', 'verify_invoice_number', 'verify_payer_reference',
        ]);
        foreach ($lines as $l) {
            $v = $l['verification'] ?? null;
            fputcsv($fh, [
                $l['line'] ?? '',
                $l['status'] ?? '',
                ! empty($l['inserted']) ? 'yes' : 'no',
                $l['cause'] ?? '',
                $l['client'] ?? '',
                $l['invoice_number'] ?? '',
                $l['amount'] ?? '',
                $l['period'] ?? '',
                $l['document_id'] ?? '',
                $l['bill_id'] ?? '',
                $l['bill_claim_number'] ?? '',
                $l['bill_invoice_number'] ?? '',
                $l['client_id'] ?? '',
                $l['match_reason'] ?? '',
                implode('|', $l['candidate_bill_ids'] ?? []),
                is_array($v) ? (($v['ok'] ?? false) ? 'yes' : 'no') : '',
                is_array($v) ? ($v['billing_status'] ?? '') : '',
                is_array($v) ? ($v['paid_amount'] ?? '') : '',
                is_array($v) ? ($v['invoice_number'] ?? '') : '',
                is_array($v) ? ($v['payer_reference'] ?? '') : '',
            ]);
        }
        fclose($fh);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, int>
     */
    protected function countStatuses(array $lines): array
    {
        $counts = [];
        foreach ($lines as $l) {
            $s = (string) ($l['status'] ?? 'unknown');
            $counts[$s] = ($counts[$s] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }
}
