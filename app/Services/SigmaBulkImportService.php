<?php

namespace App\Services;

use App\Models\BillingClaimAudit;
use App\Models\PaymentAlias;
use App\Models\PaymentMatchReview;
use App\Models\SigmaImportRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Sigma / EOB remittance importer (used by "Import Sigma report" and by the
 * agent that pulls Sigma reports).
 *
 * Each line is matched to ONE bill:
 *   1. claim / invoice number (incl. Sigma ASHA on invoice_number),
 *   2. a learned alias (name or ID as it appears on the remittance),
 *   3. client name + service month/range + amount.
 * A line that matches no bill, or more than one, is NOT guessed: it goes to the
 * "Couldn't match" review list on the Payments tab.
 *
 * After a successful post/link, the Sigma invoice # (ASHA…) is stored on the
 * bill so the next Wednesday remittance can exact-match.
 *
 * Paid within $5 of the bill = paid in full (rounding). Short by more than $5 =
 * underpaid, left for review. Payroll-safe: only payment columns change.
 *
 * Sep 2026: PDF uploads used to "simulate" payments on real bills. That is
 * removed — nothing is posted from a file that wasn't actually read.
 */
class SigmaBulkImportService
{
    public const ROUNDING_TOLERANCE = 5.00;

    public const EXACT_AMOUNT_TOLERANCE = 0.02;

    public function import(UploadedFile $file, ?int $orgId = null, string $source = 'sigma'): array
    {
        $parsed = $this->parseUploadedFile($file);
        if (($parsed['mode'] ?? null) === 'unsupported') {
            return [
                'mode' => 'unsupported',
                'parsed' => 0,
                'posted' => 0,
                'posted_amount' => 0.0,
                'unmatched' => [],
                'review' => 0,
                'message' => 'That file type can\'t be read yet. Upload the Sigma report as CSV or Excel (.xlsx). Nothing was posted.',
            ];
        }

        return $this->importRows($parsed['rows'], $orgId, $parsed['mode'], $source);
    }

    /**
     * @return array{mode: string, rows: list<array<string, mixed>>, message?: string}
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());

        if (in_array($ext, ['csv', 'txt'], true)) {
            return ['mode' => 'CSV', 'rows' => $this->parseRows($this->readCsv($file))];
        }
        if (in_array($ext, ['xlsx', 'xls'], true)) {
            return ['mode' => 'spreadsheet', 'rows' => $this->parseRows($this->readSpreadsheet($file))];
        }

        return ['mode' => 'unsupported', 'rows' => []];
    }

    /**
     * Create a staff UI import run (async progress) from an uploaded remittance file.
     */
    public function createRunFromUpload(
        UploadedFile $file,
        ?int $orgId,
        ?int $userId
    ): SigmaImportRun {
        $parsed = $this->parseUploadedFile($file);
        if (($parsed['mode'] ?? null) === 'unsupported' || $parsed['rows'] === []) {
            throw new \InvalidArgumentException(
                ($parsed['mode'] ?? null) === 'unsupported'
                    ? 'That file type can\'t be read yet. Upload CSV or Excel (.xlsx).'
                    : 'No remittance lines found in that file.'
            );
        }

        $safeName = now()->format('Y-m-d_His').'_'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $file->getClientOriginalName());
        $path = Storage::disk('local')->putFileAs('sigma-imports', $file, $safeName);

        return SigmaImportRun::create([
            'organization_id' => $orgId,
            'user_id' => $userId,
            'original_filename' => $file->getClientOriginalName(),
            'disk_path' => $path,
            'status' => SigmaImportRun::STATUS_QUEUED,
            'progress_percent' => 0,
            'progress_stage' => 'queued',
            'progress_message' => 'Queued — waiting for a worker…',
            'lines_total' => count($parsed['rows']),
            'lines_processed' => 0,
            'posted' => 0,
            'skipped' => 0,
            'review' => 0,
            'posted_amount' => 0,
            'summary' => [
                'mode' => $parsed['mode'],
                'lines' => $parsed['rows'],
                'source' => 'sigma',
            ],
        ]);
    }

    /**
     * Process an async staff import run in chunks (Drive-sync style progress).
     */
    public function processRun(SigmaImportRun $run, int $chunkSize = 25): SigmaImportRun
    {
        $run->refresh();
        if (in_array($run->status, [
            SigmaImportRun::STATUS_COMPLETED,
            SigmaImportRun::STATUS_FAILED,
            SigmaImportRun::STATUS_CANCELLED,
        ], true)) {
            return $run;
        }

        $lines = $run->summary['lines'] ?? [];
        if (! is_array($lines) || $lines === []) {
            $run->forceFill([
                'status' => SigmaImportRun::STATUS_FAILED,
                'progress_stage' => 'failed',
                'progress_message' => 'No remittance lines on this run.',
                'error_message' => 'Missing summary.lines',
                'completed_at' => now(),
            ])->save();

            return $run->fresh();
        }

        $run->forceFill([
            'status' => SigmaImportRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?: now(),
            'progress_stage' => 'matching',
            'progress_message' => 'Matching remittance lines…',
            'lines_total' => count($lines),
        ])->save();

        $cursor = (int) ($run->summary['cursor'] ?? 0);
        $total = count($lines);
        $chunkSize = max(1, $chunkSize);
        $orgId = $run->organization_id ? (int) $run->organization_id : null;
        $source = (string) ($run->summary['source'] ?? 'sigma');
        $mode = (string) ($run->summary['mode'] ?? 'CSV');

        $posted = (int) $run->posted;
        $skipped = (int) $run->skipped;
        $review = (int) $run->review;
        $postedAmt = (float) $run->posted_amount;

        while ($cursor < $total) {
            $run->refresh();
            if ($run->cancel_requested_at) {
                return $this->finalizeCancelledRun($run, $cursor, $posted, $skipped, $review, $postedAmt);
            }

            $chunk = array_slice($lines, $cursor, $chunkSize);
            $detailed = $this->importRowsDetailed($chunk, $orgId, $mode, $source, false);
            $summary = $detailed['summary'];

            $posted += (int) ($summary['posted'] ?? 0);
            $skipped += (int) ($summary['skipped'] ?? 0);
            $review += (int) ($summary['review'] ?? 0);
            $postedAmt += (float) ($summary['posted_amount'] ?? 0);
            $cursor += count($chunk);

            $percent = $total > 0 ? (int) floor(($cursor / $total) * 100) : 100;
            $summaryState = $run->summary ?? [];
            $summaryState['cursor'] = $cursor;
            $summaryState['last_chunk_message'] = $summary['message'] ?? null;

            $run->forceFill([
                'status' => SigmaImportRun::STATUS_RUNNING,
                'lines_processed' => $cursor,
                'posted' => $posted,
                'skipped' => $skipped,
                'review' => $review,
                'posted_amount' => round($postedAmt, 2),
                'progress_percent' => min(99, $percent),
                'progress_stage' => 'matching',
                'progress_message' => 'Matched '.$cursor.' of '.$total.' lines…',
                'summary' => $summaryState,
            ])->save();
        }

        $finalMessage = 'Sigma import: '.$posted.' payment'.($posted === 1 ? '' : 's')
            .' posted totaling $'.number_format($postedAmt, 2)
            .($skipped ? '; '.$skipped.' already on file (skipped)' : '')
            .($review ? '; '.$review.' line'.($review === 1 ? '' : 's').' need a match on Payments → Couldn\'t match' : ($total ? '; all matched' : '')).'.';

        $summaryState = $run->summary ?? [];
        unset($summaryState['lines']); // drop bulk payload once done
        $summaryState['cursor'] = $cursor;
        $summaryState['final_message'] = $finalMessage;

        $run->forceFill([
            'status' => SigmaImportRun::STATUS_COMPLETED,
            'lines_processed' => $total,
            'posted' => $posted,
            'skipped' => $skipped,
            'review' => $review,
            'posted_amount' => round($postedAmt, 2),
            'progress_percent' => 100,
            'progress_stage' => 'completed',
            'progress_message' => $finalMessage,
            'summary' => $summaryState,
            'completed_at' => now(),
        ])->save();

        \Illuminate\Support\Facades\Cache::forever('billing.sigma_last_import', now()->format('M j, g:i A'));

        return $run->fresh();
    }

    public function requestCancelRun(SigmaImportRun $run, bool $force = false): SigmaImportRun
    {
        if (in_array($run->status, [
            SigmaImportRun::STATUS_COMPLETED,
            SigmaImportRun::STATUS_FAILED,
            SigmaImportRun::STATUS_CANCELLED,
        ], true)) {
            return $run;
        }

        if ($force || $run->cancel_requested_at) {
            return $this->forceCancelRun($run, 'Import stopped.');
        }

        $run->forceFill([
            'cancel_requested_at' => now(),
            'progress_stage' => 'cancelling',
            'progress_message' => 'Stopping… finishing current chunk',
        ])->save();

        return $run->fresh();
    }

    public function forceCancelRun(SigmaImportRun $run, ?string $message = null): SigmaImportRun
    {
        $message = $message ?: 'Import stopped.';
        $summary = $run->summary ?? [];
        unset($summary['lines']);

        $run->forceFill([
            'cancel_requested_at' => $run->cancel_requested_at ?: now(),
            'status' => SigmaImportRun::STATUS_CANCELLED,
            'progress_stage' => 'cancelled',
            'progress_message' => $message,
            'progress_percent' => (int) $run->progress_percent,
            'summary' => $summary,
            'completed_at' => now(),
        ])->save();

        return $run->fresh();
    }

    protected function finalizeCancelledRun(
        SigmaImportRun $run,
        int $cursor,
        int $posted,
        int $skipped,
        int $review,
        float $postedAmt
    ): SigmaImportRun {
        $summary = $run->summary ?? [];
        unset($summary['lines']);
        $summary['cursor'] = $cursor;
        $message = 'Import stopped after '.$cursor.' line'.($cursor === 1 ? '' : 's')
            .'. '.$posted.' posted · '.$skipped.' skipped · '.$review.' in review.';

        $run->forceFill([
            'status' => SigmaImportRun::STATUS_CANCELLED,
            'lines_processed' => $cursor,
            'posted' => $posted,
            'skipped' => $skipped,
            'review' => $review,
            'posted_amount' => round($postedAmt, 2),
            'progress_stage' => 'cancelled',
            'progress_message' => $message,
            'summary' => $summary,
            'completed_at' => now(),
        ])->save();

        return $run->fresh();
    }

    /**
     * Import already-parsed lines (the agent calls this directly).
     *
     * @param  list<array{client: ?string, amount: ?float, claim: ?string, period: ?string, reference: ?string, hours?: ?float, paid_on?: ?string}>  $rows
     */
    public function importRows(array $rows, ?int $orgId, string $mode = 'lines', string $source = 'sigma'): array
    {
        $detailed = $this->importRowsDetailed($rows, $orgId, $mode, $source, false);

        return $detailed['summary'];
    }

    /**
     * Same matcher/poster as the Wednesday API, with a per-line report.
     *
     * @param  list<array{client: ?string, amount: ?float, claim: ?string, period: ?string, reference: ?string, hours?: ?float, paid_on?: ?string}>  $rows
     * @return array{
     *   summary: array<string, mixed>,
     *   lines: list<array<string, mixed>>
     * }
     */
    public function importRowsDetailed(
        array $rows,
        ?int $orgId,
        string $mode = 'lines',
        string $source = 'sigma',
        bool $dryRun = false
    ): array {
        $claims = BillingClaimAudit::query()->withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(fn ($q) => $q->whereNull('billing_status')->orWhere('billing_status', '!=', BillingClaimAudit::BILLING_VOIDED))
            ->with('client')->get();

        $byNumber = [];
        foreach ($claims as $c) {
            foreach ([$c->claim_number, $c->invoice_number, $c->claimmd_reference_id] as $n) {
                if ($n) {
                    $byNumber[strtoupper(trim($n))] = $c;
                }
            }
        }

        $aliases = PaymentAlias::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('source', $source)->pluck('client_id', 'alias');

        $posted = 0;
        $postedAmt = 0.0;
        $review = 0;
        $skipped = 0;
        $parsed = 0;
        $refs = [];
        $paidOns = [];
        $lineReports = [];

        foreach ($rows as $index => $row) {
            if (($row['amount'] ?? null) === null && ! ($row['claim'] ?? null)) {
                $lineReports[] = [
                    'line' => $index + 1,
                    'status' => 'skipped',
                    'inserted' => false,
                    'cause' => 'Missing amount and invoice number',
                    'client' => $row['client'] ?? null,
                    'invoice_number' => $row['claim'] ?? null,
                    'amount' => $row['amount'] ?? null,
                    'period' => $row['period'] ?? null,
                    'document_id' => $row['reference'] ?? null,
                    'bill_id' => null,
                    'bill_claim_number' => null,
                    'bill_invoice_number' => null,
                    'match_reason' => null,
                    'candidate_bill_ids' => [],
                    'verification' => null,
                ];

                continue;
            }
            $parsed++;

            if (! empty($row['reference'])) {
                $refs[$row['reference']] = ($refs[$row['reference']] ?? 0) + (float) ($row['amount'] ?? 0);
            }
            if (! empty($row['paid_on'])) {
                $paidOns[$row['paid_on']] = true;
            }

            [$claim, $reason, $candidates] = $this->match($row, $claims, $byNumber, $aliases);

            if ($claim && $row['amount'] !== null) {
                // Re-upload / API replay guards: don't overwrite a good payment.
                if ($this->isAlreadyPosted($claim, $row)) {
                    $skipped++;
                    $lineReports[] = [
                        'line' => $index + 1,
                        'status' => 'already_posted',
                        'inserted' => false,
                        'cause' => 'Already posted — same bill already has this payment amount (skipped)',
                        'client' => $row['client'] ?? null,
                        'invoice_number' => $row['claim'] ?? null,
                        'amount' => $row['amount'] ?? null,
                        'period' => $row['period'] ?? null,
                        'document_id' => $row['reference'] ?? null,
                        'bill_id' => $claim->id,
                        'bill_claim_number' => $claim->claim_number,
                        'bill_invoice_number' => $claim->invoice_number,
                        'client_id' => $claim->client_id,
                        'match_reason' => 'already_posted',
                        'candidate_bill_ids' => [],
                        'verification' => null,
                    ];

                    continue;
                }

                if ($this->hasConflictingPayment($claim, $row)) {
                    $conflictReason = 'Bill already paid with a different amount — not overwritten';
                    $this->queueReviewRow(
                        $dryRun,
                        $orgId ?? $claim->organization_id,
                        $source,
                        $row,
                        $conflictReason,
                        collect([$claim])
                    );
                    $review++;
                    $lineReports[] = [
                        'line' => $index + 1,
                        'status' => $dryRun ? 'would_review' : 'review',
                        'inserted' => false,
                        'cause' => $conflictReason,
                        'client' => $row['client'] ?? null,
                        'invoice_number' => $row['claim'] ?? null,
                        'amount' => $row['amount'] ?? null,
                        'period' => $row['period'] ?? null,
                        'document_id' => $row['reference'] ?? null,
                        'bill_id' => $claim->id,
                        'bill_claim_number' => $claim->claim_number,
                        'bill_invoice_number' => $claim->invoice_number,
                        'client_id' => $claim->client_id,
                        'match_reason' => $conflictReason,
                        'candidate_bill_ids' => [$claim->id],
                        'verification' => null,
                    ];

                    continue;
                }

                $beforeInvoice = $claim->invoice_number;
                if ($dryRun) {
                    // Keep later lines from claiming the same open bill in this mock run.
                    $claim->billing_status = BillingClaimAudit::BILLING_PAID;
                    $claim->claim_status = BillingClaimAudit::STATUS_PAID;
                    $claim->paid_amount = (float) $row['amount'];
                    if (($row['claim'] ?? null) && (trim((string) ($claim->invoice_number ?? '')) === ''
                        || strcasecmp((string) $claim->invoice_number, (string) $claim->claim_number) === 0)) {
                        $claim->invoice_number = trim((string) $row['claim']);
                    }
                    foreach ([$claim->claim_number, $claim->invoice_number, $claim->claimmd_reference_id] as $n) {
                        if ($n) {
                            $byNumber[strtoupper(trim($n))] = $claim;
                        }
                    }
                } else {
                    $this->post($claim, $row);
                    foreach ([$claim->claim_number, $claim->invoice_number, $claim->claimmd_reference_id] as $n) {
                        if ($n) {
                            $byNumber[strtoupper(trim($n))] = $claim;
                        }
                    }
                }
                $posted++;
                $postedAmt += (float) $row['amount'];

                $verification = null;
                if (! $dryRun) {
                    $fresh = $claim->fresh();
                    $verification = [
                        'billing_status' => $fresh?->billing_status,
                        'paid_amount' => $fresh?->paid_amount !== null ? (float) $fresh->paid_amount : null,
                        'invoice_number' => $fresh?->invoice_number,
                        'payer_reference' => $fresh?->payer_reference,
                        'ok' => $fresh
                            && abs((float) $fresh->paid_amount - (float) $row['amount']) < 0.02
                            && in_array($fresh->billing_status, [
                                BillingClaimAudit::BILLING_PAID,
                                BillingClaimAudit::BILLING_UNDERPAID,
                            ], true),
                    ];
                }

                $lineReports[] = [
                    'line' => $index + 1,
                    'status' => $dryRun ? 'would_post' : 'posted',
                    'inserted' => ! $dryRun,
                    'cause' => $dryRun
                        ? 'Unique match — would post payment (dry-run)'
                        : 'Posted payment to matched bill',
                    'client' => $row['client'] ?? null,
                    'invoice_number' => $row['claim'] ?? null,
                    'amount' => $row['amount'] ?? null,
                    'period' => $row['period'] ?? null,
                    'document_id' => $row['reference'] ?? null,
                    'bill_id' => $claim->id,
                    'bill_claim_number' => $claim->claim_number,
                    'bill_invoice_number' => $claim->invoice_number ?: $beforeInvoice,
                    'client_id' => $claim->client_id,
                    'match_reason' => 'unique_match',
                    'candidate_bill_ids' => [],
                    'verification' => $verification,
                ];

                continue;
            }

            $reviewOrgId = $orgId ?? $candidates->first()?->organization_id;
            $queued = $this->queueReviewRow(
                $dryRun,
                $reviewOrgId,
                $source,
                $row,
                $reason ?: 'Could not uniquely match a bill',
                $candidates
            );
            if ($queued) {
                $review++;
            } else {
                $skipped++;
            }

            $lineReports[] = [
                'line' => $index + 1,
                'status' => $queued
                    ? ($dryRun ? 'would_review' : 'review')
                    : 'already_in_review',
                'inserted' => false,
                'cause' => $queued
                    ? ($reason ?: 'Could not uniquely match a bill')
                    : 'Already in Couldn\'t match — duplicate review not created',
                'client' => $row['client'] ?? null,
                'invoice_number' => $row['claim'] ?? null,
                'amount' => $row['amount'] ?? null,
                'period' => $row['period'] ?? null,
                'document_id' => $row['reference'] ?? null,
                'bill_id' => null,
                'bill_claim_number' => null,
                'bill_invoice_number' => null,
                'client_id' => null,
                'match_reason' => $reason,
                'candidate_bill_ids' => $candidates->pluck('id')->take(6)->values()->all(),
                'verification' => null,
            ];
        }

        if (! $dryRun && $source === 'sigma') {
            \Illuminate\Support\Facades\Cache::forever('billing.sigma_last_import', now()->format('M j, g:i A'));
        }

        $msg = ($dryRun ? 'Sigma dry-run ('.$mode.'): ' : 'Sigma import ('.$mode.'): ')
            .$posted.' payment'.($posted === 1 ? '' : 's')
            .($dryRun ? ' would post' : ' posted').' totaling $'.number_format($postedAmt, 2)
            .($skipped ? '; '.$skipped.' already on file (skipped)' : '')
            .($review ? '; '.$review.' line'.($review === 1 ? '' : 's').' need a match on Payments → Couldn\'t match' : ($parsed && ! $skipped ? '; all matched' : '')).'.';

        $primaryRef = count($refs) === 1 ? array_key_first($refs) : null;
        $primaryPaidOn = count($paidOns) === 1 ? array_key_first($paidOns) : null;

        return [
            'summary' => [
                'mode' => $mode,
                'dry_run' => $dryRun,
                'parsed' => $parsed,
                'posted' => $posted,
                'posted_amount' => $postedAmt,
                'skipped' => $skipped,
                'unmatched' => [],
                'review' => $review,
                'message' => $msg,
                'document_id' => $primaryRef,
                'check_eft_date' => $primaryPaidOn,
                'check_eft_amount' => $primaryRef !== null ? round($refs[$primaryRef], 2) : null,
            ],
            'lines' => $lineReports,
        ];
    }

    /**
     * Re-run the matcher on open Couldn't-match rows (e.g. after ASHA was
     * saved on bills, or after month-matching improvements). Posts only unique hits.
     *
     * @return array{reviewed: int, posted: int, still_open: int, posted_amount: float, message: string}
     */
    public function retryOpenReviews(?int $orgId = null, string $source = 'sigma'): array
    {
        $reviews = PaymentMatchReview::query()->withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('source', $source)
            ->where('status', PaymentMatchReview::STATUS_OPEN)
            ->orderBy('id')
            ->get();

        $claims = BillingClaimAudit::query()->withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(fn ($q) => $q->whereNull('billing_status')->orWhere('billing_status', '!=', BillingClaimAudit::BILLING_VOIDED))
            ->with('client')->get();

        $byNumber = [];
        foreach ($claims as $c) {
            foreach ([$c->claim_number, $c->invoice_number, $c->claimmd_reference_id] as $n) {
                if ($n) {
                    $byNumber[strtoupper(trim($n))] = $c;
                }
            }
        }

        $aliases = PaymentAlias::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('source', $source)->pluck('client_id', 'alias');

        $posted = 0;
        $postedAmt = 0.0;

        foreach ($reviews as $review) {
            $row = $this->normalizeRow(array_merge($review->raw_row ?? [], [
                'client' => $review->raw_name,
                'claim' => $review->raw_claim,
                'amount' => $review->amount !== null ? (float) $review->amount : null,
                'period' => $review->raw_period,
                'reference' => $review->reference,
                'hours' => $review->paid_hours,
            ]));

            [$claim, $reason, $candidates] = $this->match($row, $claims, $byNumber, $aliases);
            if (! $claim || $row['amount'] === null) {
                if ($reason !== '') {
                    $review->reason = $reason;
                    $review->candidate_ids = $candidates->pluck('id')->take(6)->values()->all();
                    $review->saveQuietly();
                }

                continue;
            }

            $this->post($claim, array_merge($row, ['source' => $source]));
            $review->update([
                'status' => PaymentMatchReview::STATUS_LINKED,
                'billing_claim_audit_id' => $claim->id,
                'reason' => 'Auto-linked on retry',
                'resolved_at' => now(),
            ]);
            $posted++;
            $postedAmt += (float) $row['amount'];

            // Keep byNumber fresh for later ASHA hits in this batch.
            foreach ([$claim->claim_number, $claim->invoice_number, $claim->claimmd_reference_id] as $n) {
                if ($n) {
                    $byNumber[strtoupper(trim($n))] = $claim;
                }
            }
            $claims = $claims->map(fn ($c) => (int) $c->id === (int) $claim->id ? $claim->fresh(['client']) : $c);
        }

        $still = PaymentMatchReview::query()->withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('source', $source)
            ->where('status', PaymentMatchReview::STATUS_OPEN)
            ->count();

        return [
            'reviewed' => $reviews->count(),
            'posted' => $posted,
            'still_open' => $still,
            'posted_amount' => $postedAmt,
            'message' => 'Sigma review retry: '.$posted.' payment'.($posted === 1 ? '' : 's')
                .' posted ($'.number_format($postedAmt, 2).'); '.$still.' still need a match.',
        ];
    }

    /**
     * @return array{0: ?BillingClaimAudit, 1: string, 2: Collection}
     */
    public function match(array $row, Collection $claims, array $byNumber, $aliases): array
    {
        if (($row['claim'] ?? null) && isset($byNumber[strtoupper(trim($row['claim']))])) {
            return [$byNumber[strtoupper(trim($row['claim']))], '', collect()];
        }
        if (($row['claim'] ?? null) && empty($row['client'])) {
            return [null, 'Claim number doesn\'t match any bill', collect()];
        }

        $month = $this->parseMonth($row['period'] ?? null);
        [$periodStart, $periodEnd] = $this->parsePeriodBounds($row['period'] ?? null);
        $amount = $row['amount'] ?? null;

        // Candidates by learned alias, else by name.
        $aliasClient = ($row['client'] ?? null) ? ($aliases[PaymentAlias::normalize($row['client'])] ?? null) : null;
        $byName = $claims->filter(function (BillingClaimAudit $c) use ($row, $aliasClient) {
            if ($aliasClient) {
                return (int) $c->client_id === (int) $aliasClient;
            }

            return ($row['client'] ?? null) && $this->nameMatch($c, $row['client']);
        });

        if ($byName->isEmpty()) {
            $byAmount = $amount !== null
                ? $claims->filter(fn ($c) => abs((float) $c->total_amount - $amount) < self::EXACT_AMOUNT_TOLERANCE && $c->effectiveClaimStatus() !== BillingClaimAudit::STATUS_PAID)
                : collect();

            return [null, $byAmount->isNotEmpty() ? 'Name doesn\'t match a client; amount fits '.$byAmount->count().' open bill'.($byAmount->count() === 1 ? '' : 's') : 'Name doesn\'t match any client', $byAmount];
        }

        $clientCount = $byName->pluck('client_id')->unique()->count();

        $pool = $byName;
        if ($month) {
            $ym = $month->format('Y-m');
            $inMonth = $pool->filter(fn ($c) => in_array($ym, $this->claimServiceMonths($c), true));
            if ($inMonth->isNotEmpty()) {
                $pool = $inMonth;
            }
        }
        $open = $pool->filter(fn ($c) => $c->effectiveClaimStatus() !== BillingClaimAudit::STATUS_PAID);
        if ($open->isNotEmpty()) {
            $pool = $open;
        }
        if ($amount !== null) {
            $withinTol = $pool->filter(fn ($c) => abs((float) $c->total_amount - $amount) <= self::ROUNDING_TOLERANCE);
            if ($withinTol->count() === 1) {
                return [$withinTol->first(), '', collect()];
            }
            if ($withinTol->count() > 1) {
                $resolved = $this->disambiguateAmountMatches($withinTol, $amount, $periodStart, $periodEnd);
                if ($resolved) {
                    return [$resolved, '', collect()];
                }

                return [null, $clientCount > 1 ? $clientCount.' clients match that name' : 'Amount fits '.$withinTol->count().' open bills', $withinTol];
            }
        }
        if ($pool->count() === 1 && $clientCount === 1) {
            return [$pool->first(), '', collect()]; // one open bill for that client/month: short or over pay
        }

        return [null, $clientCount > 1 ? $clientCount.' clients match that name' : 'Amount doesn\'t fit an open bill for this client', $pool];
    }

    public function post(BillingClaimAudit $claim, array $row): void
    {
        $amount = (float) $row['amount'];
        $total = (float) $claim->total_amount;
        $full = $amount + self::ROUNDING_TOLERANCE >= $total;

        $claim->paid_amount = $amount;
        $claim->balance_amount = max(0, round($total - $amount, 2));
        $claim->billing_status = $full ? BillingClaimAudit::BILLING_PAID : BillingClaimAudit::BILLING_UNDERPAID;
        $claim->payment_status = $amount > $total + self::ROUNDING_TOLERANCE
            ? BillingClaimAudit::PAYMENT_OVERPAID
            : ($full ? BillingClaimAudit::PAYMENT_PAID_FULL : BillingClaimAudit::PAYMENT_UNDERPAID);
        $claim->paid_at = Carbon::now();
        $claim->payment_date = $this->parseDate($row['paid_on'] ?? null) ?? Carbon::now();
        if (! empty($row['hours'])) {
            $claim->paid_hours = (float) $row['hours'];
        }
        if (! empty($row['reference'])) {
            $claim->payer_reference = $row['reference'];
        }
        $this->attachSigmaInvoiceNumber($claim, $row);
        $claim->status_detail = $full ? 'Paid' : 'Underpaid · under review';
        $claim->ai_extraction_status = 'extracted';
        $claim->ai_extracted_amount = $amount;
        $claim->ai_review_required = ! $full;
        $claim->ai_notes = 'Posted from '.($row['source'] ?? 'Sigma').' import';
        $claim->syncClaimStatusFromBillingStatus();
        $claim->saveQuietly();
    }

    /**
     * True when this remittance line is already reflected on the bill (safe re-upload).
     */
    public function isAlreadyPosted(BillingClaimAudit $claim, array $row): bool
    {
        if ($row['amount'] === null || $claim->paid_amount === null) {
            return false;
        }
        if (! $this->billHasPostedPayment($claim)) {
            return false;
        }
        if (abs((float) $claim->paid_amount - (float) $row['amount']) >= self::EXACT_AMOUNT_TOLERANCE) {
            return false;
        }

        $ref = trim((string) ($row['reference'] ?? ''));
        $existingRef = trim((string) ($claim->payer_reference ?? ''));
        if ($ref !== '' && $existingRef !== '') {
            return strcasecmp($ref, $existingRef) === 0
                || str_contains(strtoupper($existingRef), strtoupper($ref))
                || str_contains(strtoupper($ref), strtoupper($existingRef));
        }

        // Same paid amount already on a paid/underpaid bill — treat as already imported.
        return true;
    }

    /**
     * True when posting would overwrite a different payment already on the bill.
     */
    public function hasConflictingPayment(BillingClaimAudit $claim, array $row): bool
    {
        if ($row['amount'] === null || $claim->paid_amount === null) {
            return false;
        }
        if (! $this->billHasPostedPayment($claim)) {
            return false;
        }

        return abs((float) $claim->paid_amount - (float) $row['amount']) >= self::EXACT_AMOUNT_TOLERANCE;
    }

    protected function billHasPostedPayment(BillingClaimAudit $claim): bool
    {
        if (in_array($claim->billing_status, [
            BillingClaimAudit::BILLING_PAID,
            BillingClaimAudit::BILLING_UNDERPAID,
            BillingClaimAudit::BILLING_PARTIALLY_PAID,
        ], true)) {
            return true;
        }

        return $claim->effectiveClaimStatus() === BillingClaimAudit::STATUS_PAID
            || $claim->paid_at !== null;
    }

    /**
     * Create a Couldn't-match row unless an open duplicate already exists.
     *
     * @return bool true if a new review row was created (or would be in dry-run)
     */
    protected function queueReviewRow(
        bool $dryRun,
        ?int $orgId,
        string $source,
        array $row,
        string $reason,
        Collection $candidates
    ): bool {
        $exists = PaymentMatchReview::query()->withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('source', $source)
            ->where('status', PaymentMatchReview::STATUS_OPEN)
            ->where(function ($q) use ($row) {
                if (! empty($row['claim'])) {
                    $q->where('raw_claim', $row['claim']);
                } else {
                    $q->whereNull('raw_claim');
                }
            })
            ->where(function ($q) use ($row) {
                if (($row['amount'] ?? null) !== null) {
                    $q->where('amount', $row['amount']);
                } else {
                    $q->whereNull('amount');
                }
            })
            ->when(! empty($row['reference']), fn ($q) => $q->where('reference', $row['reference']))
            ->exists();

        if ($exists) {
            return false;
        }

        if ($dryRun) {
            return true;
        }

        PaymentMatchReview::create([
            'organization_id' => $orgId,
            'source' => $source,
            'reference' => $row['reference'] ?? null,
            'raw_name' => $row['client'] ?? null,
            'raw_claim' => $row['claim'] ?? null,
            'raw_period' => $row['period'] ?? null,
            'amount' => $row['amount'],
            'paid_hours' => $row['hours'] ?? null,
            'reason' => $reason,
            'candidate_ids' => $candidates->pluck('id')->take(6)->values()->all(),
            'raw_row' => $row,
            'status' => PaymentMatchReview::STATUS_OPEN,
        ]);

        return true;
    }

    /**
     * Persist Sigma ASHA (or other remittance invoice #) onto the bill so the
     * next import can exact-match. Does not overwrite a different ASHA already stored.
     */
    public function attachSigmaInvoiceNumber(BillingClaimAudit $claim, array $row): void
    {
        $sigmaInv = trim((string) ($row['claim'] ?? $row['invoice_number'] ?? ''));
        if ($sigmaInv === '') {
            return;
        }

        $current = trim((string) ($claim->invoice_number ?? ''));
        $claimNumber = trim((string) ($claim->claim_number ?? ''));

        if ($current === '' || strcasecmp($current, $claimNumber) === 0) {
            $claim->invoice_number = $sigmaInv;

            return;
        }

        // Already has this Sigma invoice (any casing) — keep as-is.
        if (strcasecmp($current, $sigmaInv) === 0) {
            return;
        }
    }

    // ---- readers --------------------------------------------------------

    private function readCsv(UploadedFile $file): array
    {
        $rows = [];
        if (($h = fopen($file->getRealPath(), 'r')) !== false) {
            while (($d = fgetcsv($h)) !== false) {
                $rows[] = $d;
            }
            fclose($h);
        }

        return $rows;
    }

    private function readSpreadsheet(UploadedFile $file): array
    {
        $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();

        return $sheet->toArray(null, true, false, false);
    }

    public function parseRows(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => is_array($r) && array_filter($r, fn ($v) => trim((string) $v) !== '')));
        if (count($rows) < 2) {
            return [];
        }
        $header = array_map(fn ($h) => $this->norm($h), $rows[0]);
        // Prefer Sigma EFT export headers (line_amount, invoice_number, document_id,
        // svc_start) over softer matches that would grab check_eft_amount / vendor_name.
        $col = [
            'client' => $this->findCol($header, ['client name', 'client', 'member', 'patient', 'recipient', 'beneficiary', 'name']),
            'amount' => $this->findCol($header, ['line amount', 'gross amount', 'paid amount', 'amount paid', 'payment amount', 'reimbursement', 'payment', 'amount']),
            'claim' => $this->findCol($header, ['invoice number', 'claim number', 'claim id', 'invoice', 'icn', 'tcn', 'claim']),
            'period' => $this->findCol($header, ['svc start', 'service start', 'service month', 'period', 'month', 'dos', 'service date']),
            'period_end' => $this->findCol($header, ['svc end', 'service end']),
            'reference' => $this->findCol($header, ['document id', 'check eft no', 'reference', 'trace', 'remittance', 'eft', 'check']),
            'hours' => $this->findCol($header, ['paid hours', 'hours paid', 'hours', 'units paid']),
            'paid_on' => $this->findCol($header, ['check eft date', 'paid date', 'payment date', 'eft date', 'check date']),
        ];

        $out = [];
        foreach (array_slice($rows, 1) as $r) {
            $get = function ($key) use ($col, $r) {
                $i = $col[$key] ?? null;

                return $i !== null && array_key_exists($i, $r) ? trim((string) $r[$i]) : null;
            };
            $hours = $get('hours');
            $period = $get('period');
            $periodEnd = $get('period_end');
            if ($period && $periodEnd) {
                $period = $period.' - '.$periodEnd;
            }
            $out[] = $this->normalizeRow([
                'client' => $get('client'),
                'amount' => $this->money($get('amount')),
                'claim' => $get('claim'),
                'period' => $period,
                'reference' => $get('reference'),
                'hours' => $hours !== null && $hours !== '' ? (float) preg_replace('/[^0-9.]/', '', $hours) : null,
                'paid_on' => $get('paid_on'),
            ]);
        }

        return $out;
    }

    /**
     * Normalize a remittance line from API JSON (canonical keys or Sigma EFT field names).
     *
     * @param  array<string, mixed>  $row
     * @return array{client: ?string, amount: ?float, claim: ?string, period: ?string, reference: ?string, hours: ?float, paid_on: ?string}
     */
    public function normalizeRow(array $row): array
    {
        $client = $row['client'] ?? $row['client_name'] ?? null;
        $claim = $row['claim'] ?? $row['invoice_number'] ?? $row['claim_number'] ?? null;
        $amount = $row['amount'] ?? $row['line_amount'] ?? $row['gross_amount'] ?? null;
        $reference = $row['reference'] ?? $row['document_id'] ?? $row['check_eft_no'] ?? null;
        $paidOn = $row['paid_on'] ?? $row['check_eft_date'] ?? $row['payment_date'] ?? null;
        $hours = $row['hours'] ?? $row['paid_hours'] ?? null;
        $period = $row['period'] ?? null;
        if ($period === null && ! empty($row['svc_start'])) {
            $period = (string) $row['svc_start'];
            if (! empty($row['svc_end'])) {
                $period .= ' - '.$row['svc_end'];
            }
        }

        if (is_string($amount)) {
            $amount = $this->money($amount);
        } elseif ($amount !== null) {
            $amount = (float) $amount;
        }

        if (is_string($hours) && $hours !== '') {
            $hours = (float) preg_replace('/[^0-9.]/', '', $hours);
        } elseif ($hours !== null && $hours !== '') {
            $hours = (float) $hours;
        } else {
            $hours = null;
        }

        return [
            'client' => $client !== null && trim((string) $client) !== '' ? trim((string) $client) : null,
            'amount' => $amount,
            'claim' => $claim !== null && trim((string) $claim) !== '' ? trim((string) $claim) : null,
            'period' => $period !== null && trim((string) $period) !== '' ? trim((string) $period) : null,
            'reference' => $reference !== null && trim((string) $reference) !== '' ? trim((string) $reference) : null,
            'hours' => $hours,
            'paid_on' => $paidOn !== null && trim((string) $paidOn) !== '' ? trim((string) $paidOn) : null,
        ];
    }

    // ---- helpers --------------------------------------------------------

    /**
     * When several open bills share a near-identical amount, narrow without guessing:
     * 1) exact cent match, 2) service-date overlap with bill period.
     */
    protected function disambiguateAmountMatches(
        Collection $candidates,
        float $amount,
        ?Carbon $periodStart,
        ?Carbon $periodEnd
    ): ?BillingClaimAudit {
        $penny = $candidates->filter(
            fn ($c) => abs((float) $c->total_amount - $amount) < self::EXACT_AMOUNT_TOLERANCE
        );
        if ($penny->count() === 1) {
            return $penny->first();
        }

        $pool = $penny->isNotEmpty() ? $penny : $candidates;
        if ($periodStart && $periodEnd) {
            $overlap = $pool->filter(function (BillingClaimAudit $c) use ($periodStart, $periodEnd) {
                [$ps, $pe] = $this->claimPeriodBounds($c);
                if (! $ps || ! $pe) {
                    return false;
                }

                return $ps->lte($periodEnd) && $pe->gte($periodStart);
            });
            if ($overlap->count() === 1) {
                return $overlap->first();
            }
        }

        return null;
    }

    /**
     * @return list<string> Y-m months covered by the bill
     */
    protected function claimServiceMonths(BillingClaimAudit $c): array
    {
        $months = [];
        foreach ([$c->billing_period, $c->period_start, $c->period_end] as $d) {
            if ($d) {
                $months[Carbon::parse($d)->format('Y-m')] = true;
            }
        }

        return array_keys($months);
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    protected function claimPeriodBounds(BillingClaimAudit $c): array
    {
        $start = $c->period_start
            ? Carbon::parse($c->period_start)->startOfDay()
            : ($c->billing_period ? Carbon::parse($c->billing_period)->startOfMonth() : null);
        $end = $c->period_end
            ? Carbon::parse($c->period_end)->endOfDay()
            : ($start ? $start->copy()->endOfMonth() : null);

        return [$start, $end];
    }

    /**
     * Parse "M/D/YYYY - M/D/YYYY" or a single date from remittance period.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    protected function parsePeriodBounds(?string $v): array
    {
        if (! $v || trim($v) === '') {
            return [null, null];
        }
        if (preg_match('/^(.+?)\s*-\s*(.+)$/', trim($v), $m)) {
            $start = $this->parseDate(trim($m[1]));
            $end = $this->parseDate(trim($m[2]));

            return [
                $start?->copy()->startOfDay(),
                $end?->copy()->endOfDay(),
            ];
        }
        $d = $this->parseDate($v);

        return [
            $d?->copy()->startOfMonth(),
            $d?->copy()->endOfMonth(),
        ];
    }

    private function nameMatch(BillingClaimAudit $c, string $name): bool
    {
        $client = $c->client;
        if (! $client) {
            return false;
        }
        $full = $this->norm(($client->first_name ?? '').' '.($client->last_name ?? ''));
        $q = $this->norm(str_replace(',', ' ', $name));
        if ($full === '' || $q === '') {
            return false;
        }
        foreach (array_filter(explode(' ', $q)) as $t) {
            if (strlen($t) > 1 && ! str_contains($full, $t)) {
                return false;
            }
        }

        return true;
    }

    private function findCol(array $header, array $keywords): ?int
    {
        foreach ($keywords as $kw) {
            foreach ($header as $i => $h) {
                if ($h !== '' && str_contains($h, $kw)) {
                    return $i;
                }
            }
        }

        return null;
    }

    private function norm($v): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(preg_replace('/[^a-z0-9 ]/i', ' ', (string) $v))));
    }

    private function money(?string $v): ?float
    {
        if ($v === null || trim($v) === '') {
            return null;
        }
        $v = preg_replace('/[^0-9.\-]/', '', $v);

        return $v === '' ? null : (float) $v;
    }

    private function parseDate(?string $v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function parseMonth(?string $v): ?Carbon
    {
        $d = $this->parseDate($v);

        return $d ? $d->copy()->startOfMonth() : null;
    }
}
