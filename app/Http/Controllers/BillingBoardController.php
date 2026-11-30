<?php

namespace App\Http\Controllers;

use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\BillingClaimAudit;
use App\Models\PaymentAlias;
use App\Models\PaymentMatchReview;
use App\Models\SigmaStatement;
use Illuminate\Support\Facades\Storage;
use App\Services\Billing\BankFeedService;
use App\Services\Billing\BillingBoardService;
use App\Services\Billing\BillingStatusRequestService;
use App\Services\BillingClaimAuditWorkflowService;
use App\Services\SigmaBulkImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Billing & Claims board (Bills · Payments · Deposits), VELORA Sep 2026.
 * Every number comes from BillingBoardService. Every action here is logged on
 * the bill's activity trail with who did it.
 */
class BillingBoardController extends Controller
{
    public function __construct(
        protected BillingBoardService $board,
        protected BillingClaimAuditWorkflowService $workflow,
    ) {}

    protected function orgId(): ?int
    {
        $user = auth()->user();

        return $user && $user->isSuperAdmin() ? null : $user?->organization_id;
    }

    protected function back(Request $request, array $extra = [])
    {
        // Return to the view / tab / filters the action was taken from.
        $keys = ['view', 'month', 'program', 'tab', 'q', 'pk', 'pm', 'pp', 'dt', 'page'];
        parse_str((string) parse_url(url()->previous(), PHP_URL_QUERY), $prev);
        $keep = array_filter(array_merge(array_intersect_key($prev, array_flip($keys)), $request->only($keys)), fn ($v) => is_string($v) && $v !== '');

        return redirect()->route('billing-claims-audit.index', array_merge($keep, $extra));
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', BillingClaimAudit::class);

        $data = $this->board->build($this->orgId(), [
            'view' => in_array($request->query('view'), ['bills', 'pay', 'dep'], true) ? $request->query('view') : 'bills',
            // Old links (and redirects from the classic actions) pass ?period=YYYY-MM.
            'month' => $request->query('month', $request->query('period', 'all')),
            'program' => $request->query('program', 'all'),
            // Bills opens on Rejected: the bills that need fixing first.
            'tab' => $request->query('tab', 'rej'),
            'q' => $request->query('q'),
            'page' => (int) $request->query('page', 1),
            'pk' => $request->query('pk'),
            'pm' => $request->query('pm', 'all'),
            'pp' => $request->query('pp', 'all'),
            'dt' => $request->query('dt', 'wait'),
        ]);

        return view('pages.billing-claims-audit.board', $data + ['title' => 'Billing & Claims']);
    }

    /** Request status on one sent bill (DHS: ASW email draft · MICH: Claim.MD check). */
    public function requestStatus(Request $request, BillingClaimAudit $billing_claims_audit, BillingStatusRequestService $svc)
    {
        $this->authorize('update', $billing_claims_audit);
        $r = $svc->request($billing_claims_audit, auth()->id());

        return $this->back($request)->with($r['ok'] ? 'success' : 'warning', $r['message']);
    }

    /** Request status on every unpaid bill in the current filter (skips bills asked in the last 7 days). */
    public function requestStatusBulk(Request $request, BillingStatusRequestService $svc)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $ids = collect(explode(',', (string) $request->input('ids')))->map(fn ($v) => (int) $v)->filter()->take(500);
        $asked = 0;
        $skipped = 0;
        foreach (BillingClaimAudit::whereIn('id', $ids)->get() as $bill) {
            if ($bill->status_requested_at && $bill->status_requested_at->gt(now()->subDays(7))) {
                $skipped++;

                continue;
            }
            $r = $svc->request($bill, auth()->id());
            $r['ok'] ? $asked++ : $skipped++;
        }

        return $this->back($request)->with('success', 'Status requested on '.$asked.' bill'.($asked === 1 ? '' : 's').($skipped ? ' · '.$skipped.' skipped (asked in the last 7 days, or no ASW email on file)' : '').'.');
    }

    /** Record what the payer / ASW said. */
    public function setStatus(Request $request, BillingClaimAudit $billing_claims_audit)
    {
        $this->authorize('update', $billing_claims_audit);
        $data = $request->validate([
            'status' => 'required|in:processing,paid,partial,denied,needs_info',
            'reply_date' => 'nullable|date|before_or_equal:today',
            'note' => 'nullable|string|max:1000',
            'paid_amount' => 'nullable|numeric|min:0|max:1000000',
        ]);
        $a = $billing_claims_audit;
        $label = ['processing' => 'Still processing', 'paid' => 'Paid', 'partial' => 'Partially paid', 'denied' => 'Denied', 'needs_info' => 'Needs info from us'][$data['status']];

        if (in_array($data['status'], ['paid', 'partial'], true)) {
            if (! isset($data['paid_amount'])) {
                return $this->back($request)->withErrors(['paid_amount' => 'Enter the amount paid.'])->with('warning', 'Enter the amount paid.');
            }
            $this->workflow->applyEobPayment($a, [
                'paid_amount' => $data['paid_amount'],
                'payment_date' => $data['reply_date'] ?? now()->toDateString(),
            ], auth()->id());
        } elseif ($data['status'] === 'denied') {
            $a->billing_status = BillingClaimAudit::BILLING_DENIED;
            $a->rejection_reason = $data['note'] ?: $a->rejection_reason;
            $a->syncClaimStatusFromBillingStatus();
        }
        $a->status_detail = $label;
        $this->workflow->appendActivity($a, 'Status set: '.$label, auth()->id(), trim(($data['reply_date'] ?? '').' '.($data['note'] ?? '')) ?: null);
        $a->updated_by = auth()->id();
        $a->save();

        return $this->back($request)->with('success', 'Status saved: '.$label.'.');
    }

    /** Allow a second bill for the same client, month and caregiver (e.g. a corrected resend). */
    public function overrideDuplicate(Request $request, BillingClaimAudit $billing_claims_audit)
    {
        $this->authorize('update', $billing_claims_audit);
        $data = $request->validate(['reason' => 'required|string|min:5|max:500']);
        $a = $billing_claims_audit;
        $a->duplicate_override_reason = $data['reason'];
        $a->duplicate_overridden_by = auth()->id();
        $a->duplicate_overridden_at = now();
        $this->workflow->appendActivity($a, 'Duplicate override', auth()->id(), $data['reason']);
        $a->save();

        return $this->back($request)->with('success', 'Override saved. This bill is allowed alongside the other one.');
    }

    /**
     * Settle an under / over payment, or close out a rejected bill that can't be
     * fixed: ask ASW · carry to next month · caregiver owes it (deduct from next
     * month's hours) · request repayment from caregiver · write off.
     */
    public function settleVariance(Request $request, BillingClaimAudit $billing_claims_audit, BillingStatusRequestService $svc, \App\Services\Payroll\CaregiverDeductionService $owed)
    {
        $this->authorize('update', $billing_claims_audit);
        $data = $request->validate([
            'resolution' => 'required|in:ask_asw,carry_forward,payroll,caregiver_deduct,caregiver_repay,write_off,accept_over',
            'note' => 'nullable|string|max:1000',
            'hours' => 'nullable|numeric|min:0.01|max:1000',
        ]);
        $a = $billing_claims_audit;
        $resolution = $data['resolution'] === 'payroll' ? 'caregiver_deduct' : $data['resolution'];
        $rejected = $a->effectiveClaimStatus() === BillingClaimAudit::STATUS_REJECTED;
        $source = $rejected ? \App\Models\CaregiverDeduction::SOURCE_REJECTED : \App\Models\CaregiverDeduction::SOURCE_UNDERPAID;

        if ($rejected && ! in_array($resolution, ['ask_asw', 'caregiver_deduct', 'caregiver_repay', 'write_off'], true)) {
            return $this->back($request)->with('warning', 'That option isn\'t available for a rejected bill.');
        }
        if (in_array($resolution, ['caregiver_deduct', 'caregiver_repay'], true)) {
            if (! $a->employee_id) {
                return $this->back($request)->with('warning', 'This bill has no caregiver on it, so nothing can be charged back.');
            }
            if ($resolution === 'caregiver_deduct' && ! $owed->caregiverActive($a->employee)) {
                return $this->back($request)->with('warning', 'This caregiver is no longer active, so it can\'t come out of pay. Request repayment or write it off.');
            }
            if (\App\Models\CaregiverDeduction::where('billing_claim_audit_id', $a->id)->whereIn('status', ['open', 'repayment_requested'])->exists()) {
                return $this->back($request)->with('warning', 'The caregiver already owes hours for this bill. Change it from the caregiver\'s Pay tab.');
            }
        }

        $diff = round((float) ($a->paid_amount ?? 0) - (float) $a->total_amount, 2);
        $hours = isset($data['hours']) ? (float) $data['hours'] : $owed->suggestedHours($a, $source);
        $hrs = rtrim(rtrim(number_format($hours, 2), '0'), '.');
        $labels = [
            'ask_asw' => 'Asked the ASW to pay the difference',
            'carry_forward' => 'Carried to next month as owed',
            'caregiver_deduct' => 'Caregiver owes '.$hrs.' hrs · deducted from their next month\'s hours',
            'caregiver_repay' => 'Repayment of '.$hrs.' hrs requested from the caregiver',
            'write_off' => 'Written off as a loss',
            'accept_over' => 'Overpayment accepted',
        ];

        $a->variance_resolution = $resolution;
        $a->variance_note = $data['note'] ?? null;
        $a->variance_resolved_by = auth()->id();
        $a->variance_resolved_at = now();

        $msg = $labels[$resolution].'.';
        DB::transaction(function () use ($a, $resolution, $svc, $owed, $source, $hours, $data, $labels, $diff, $rejected, &$msg) {
            if ($resolution === 'ask_asw') {
                $r = $svc->request($a, auth()->id());
                $msg .= ' '.$r['message'];
            } else {
                if (in_array($resolution, ['caregiver_deduct', 'caregiver_repay'], true)) {
                    $owed->create($a, $source, $resolution === 'caregiver_deduct' ? 'payroll' : 'repayment', $hours, $data['note'] ?? null, auth()->id());
                    $msg .= $resolution === 'caregiver_deduct' ? ' It shows on the caregiver\'s Pay tab and the client\'s authorization.' : ' Confirm it on the caregiver\'s Pay tab once it\'s received.';
                } elseif ($resolution === 'write_off' && $a->employee_id) {
                    $owed->create($a, $source, 'write_off', $hours, $data['note'] ?? null, auth()->id());
                }
                // The difference is recorded, not lost.
                $short = $rejected ? (float) $a->total_amount : ($diff < 0 ? abs($diff) : 0);
                $a->adjustment_amount = $short > 0 ? $short : $a->adjustment_amount;
                $a->adjustment_reason = $labels[$resolution].(! empty($data['note']) ? ' — '.$data['note'] : '');
                $a->balance_amount = 0;
                if (! $rejected) {
                    $a->billing_status = BillingClaimAudit::BILLING_PARTIALLY_PAID;
                    $a->syncClaimStatusFromBillingStatus();
                }
            }
            $this->workflow->appendActivity($a, $rejected ? 'Rejected bill settled' : 'Payment difference settled', auth()->id(), $labels[$resolution].($rejected ? '' : ' ($'.number_format(abs($diff), 2).')').(! empty($data['note']) ? ' — '.$data['note'] : ''));
            $a->save();
        });

        return $this->back($request, $rejected ? [] : ['view' => 'pay'])->with('success', $msg);
    }

    /** Link a "Couldn't match" payment line to a bill; remember the name for next time. */
    public function reviewLink(Request $request, PaymentMatchReview $review, SigmaBulkImportService $matcher)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $data = $request->validate(['bill_id' => 'required|integer', 'remember' => 'nullable|boolean']);
        if ($review->status !== PaymentMatchReview::STATUS_OPEN) {
            return $this->back($request, ['view' => 'pay'])->with('warning', 'That line was already handled.');
        }
        $bill = BillingClaimAudit::findOrFail($data['bill_id']);
        $this->authorize('update', $bill);

        DB::transaction(function () use ($review, $bill, $matcher, $data) {
            $matcher->post($bill, array_merge($review->raw_row ?? [], [
                'amount' => (float) $review->amount,
                'reference' => $review->reference,
                'hours' => $review->paid_hours,
                'claim' => $review->raw_claim ?? (($review->raw_row ?? [])['claim'] ?? null),
                'period' => $review->raw_period ?? (($review->raw_row ?? [])['period'] ?? null),
                'paid_on' => ($review->raw_row ?? [])['paid_on'] ?? null,
                'source' => $review->sourceLabel(),
            ]));
            $this->workflow->appendActivity($bill, 'Payment linked from review', auth()->id(), $review->sourceLabel().' · $'.number_format((float) $review->amount, 2));
            $bill->save();

            if (($data['remember'] ?? true) && $review->raw_name) {
                PaymentAlias::updateOrCreate(
                    ['organization_id' => $bill->organization_id, 'source' => $review->source, 'alias' => PaymentAlias::normalize($review->raw_name)],
                    ['client_id' => $bill->client_id, 'created_by' => auth()->id()]
                );
            }

            $review->update([
                'status' => PaymentMatchReview::STATUS_LINKED,
                'billing_claim_audit_id' => $bill->id,
                'resolved_by' => auth()->id(),
                'resolved_at' => now(),
            ]);
        });

        return $this->back($request, ['view' => 'pay', 'pk' => 'review'])->with('success', 'Payment linked to '.trim(optional($bill->client)->first_name.' '.optional($bill->client)->last_name).'\'s '.optional($bill->billing_period)->format('M Y').' bill.');
    }

    public function reviewDismiss(Request $request, PaymentMatchReview $review)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $review->update(['status' => PaymentMatchReview::STATUS_NOT_OURS, 'resolved_by' => auth()->id(), 'resolved_at' => now()]);

        return $this->back($request, ['view' => 'pay', 'pk' => 'review'])->with('success', 'Marked "not ours". It stays in the log.');
    }

    /** Confirm a check / EFT reached the bank (Ali's click — never automatic). */
    public function depositConfirm(Request $request)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $data = $request->validate(['group' => 'required|string|max:200', 'bank_transaction_id' => 'nullable|integer']);
        $orgId = $this->orgId();

        $bills = $this->board->bills($orgId)
            ->filter(fn ($a) => (float) ($a->paid_amount ?? 0) > 0 && $a->payment_date && $a->payment_date->gte($this->board->trackingStart()))
            ->whereNull('deposit_confirmed_at')
            ->filter(fn ($a) => $this->board->depositGroupKey($a) === $data['group']);

        if ($bills->isEmpty()) {
            return $this->back($request, ['view' => 'dep'])->with('warning', 'Nothing left to confirm in that group.');
        }

        $txn = ! empty($data['bank_transaction_id']) ? BankTransaction::find($data['bank_transaction_id']) : null;

        DB::transaction(function () use ($bills, $txn, $data) {
            foreach ($bills as $a) {
                $a->deposit_confirmed_at = now();
                $a->deposit_confirmed_by = auth()->id();
                $a->bank_transaction_id = $txn?->id;
                $this->workflow->appendActivity($a, 'Deposit confirmed', auth()->id(), $txn ? 'Bank deposit '.$txn->posted_on->format('M j').' $'.number_format((float) $txn->amount, 2) : 'Confirmed without a bank match');
                $a->save();
            }
            if ($txn) {
                $txn->update(['status' => 'matched', 'matched_group' => $data['group'], 'confirmed_by' => auth()->id(), 'confirmed_at' => now()]);
            }
        });

        return $this->back($request, ['view' => 'dep'])->with('success', 'Confirmed received: '.$bills->count().' patient line'.($bills->count() === 1 ? '' : 's').' · $'.number_format((float) $bills->sum('paid_amount'), 2).'.');
    }

    public function bankImport(Request $request, BankFeedService $bank)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $request->validate(['statement' => 'required|file|mimes:csv,txt|max:10240']);
        $r = $bank->importStatement($request->file('statement'), $this->orgId());

        return $this->back($request, ['view' => 'dep'])->with($r['imported'] > 0 || $r['skipped'] > 0 ? 'success' : 'warning', $r['message']);
    }

    public function plaidLinkToken(BankFeedService $bank)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        if (! $bank->plaidConfigured()) {
            return response()->json(['ok' => false, 'message' => 'Plaid keys aren\'t set up yet.'], 422);
        }
        try {
            return response()->json(['ok' => true, 'link_token' => $bank->createLinkToken(auth()->id())]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function plaidExchange(Request $request, BankFeedService $bank)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $data = $request->validate(['public_token' => 'required|string', 'institution' => 'nullable|string|max:120']);
        try {
            $conn = $bank->exchangePublicToken($data['public_token'], $this->orgId(), auth()->id(), $data['institution'] ?? null);
            $r = $bank->syncPlaid($conn);

            return response()->json(['ok' => true, 'message' => 'Connected '.$conn->institution.'. '.$r['message']]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function plaidSync(Request $request, BankFeedService $bank)
    {
        $this->authorize('runActions', BillingClaimAudit::class);
        $conn = BankConnection::query()->when($this->orgId() !== null, fn ($q) => $q->where('organization_id', $this->orgId()))->where('status', 'active')->latest()->first();
        if (! $conn) {
            return $this->back($request, ['view' => 'dep'])->with('warning', 'No bank is connected yet.');
        }
        try {
            $r = $bank->syncPlaid($conn);

            return $this->back($request, ['view' => 'dep'])->with('success', $r['message']);
        } catch (\Throwable $e) {
            return $this->back($request, ['view' => 'dep'])->with('warning', $e->getMessage());
        }
    }

    /** Download a stored Sigma (DHS) remittance statement PDF. */
    public function downloadSigmaStatement(SigmaStatement $statement)
    {
        $this->authorize('viewAny', BillingClaimAudit::class);

        $orgId = $this->orgId();
        if ($orgId !== null && (int) $statement->organization_id !== (int) $orgId) {
            abort(404);
        }

        if (! $statement->existsOnDisk()) {
            return redirect()
                ->route('billing-claims-audit.index', ['view' => 'pay'])
                ->with('warning', 'That remittance PDF is missing on disk.');
        }

        return Storage::disk($statement->disk)->download(
            $statement->path,
            $statement->original_name ?: 'sigma-statement.pdf',
            ['Content-Type' => $statement->mime ?: 'application/pdf']
        );
    }
}
