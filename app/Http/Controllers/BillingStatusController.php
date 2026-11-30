<?php

namespace App\Http\Controllers;

use App\Models\BillingClaimAudit;
use Illuminate\Http\Request;

/**
 * Invoice / claim status without any dollar amounts (Sep 29 2026).
 * Shown instead of Billing & Claims to people who have "See invoice & claim
 * status" but not "See dollar amounts". The query never selects amount columns.
 */
class BillingStatusController extends Controller
{
    public const LABELS = ['paid' => 'Paid', 'awaiting_payment' => 'Awaiting payment', 'rejected' => 'Rejected', 'not_submitted' => 'Not submitted'];

    public function index(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin() || $request->user()?->hasPermission('view_invoice_status'), 403);

        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('m')) ? $request->query('m') : null;
        $status = array_key_exists((string) $request->query('s'), self::LABELS) ? $request->query('s') : null;
        $q = trim((string) $request->query('q'));

        $monthExpr = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
            ? "SUBSTR(billing_period, 1, 7)"
            : "DATE_FORMAT(billing_period, '%Y-%m')";

        $rows = BillingClaimAudit::query()
            ->with('client:id,first_name,last_name')
            ->select(['id', 'client_id', 'claim_number', 'program_type', 'payer_name', 'billing_period', 'claim_status', 'updated_at'])
            ->when($month, fn ($x) => $x->whereRaw("{$monthExpr} = ?", [$month]))
            ->when($status, fn ($x) => $x->where('claim_status', $status))
            ->when($q !== '', fn ($x) => $x->whereHas('client', fn ($c) => $c->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%")))
            ->orderByDesc('billing_period')->orderBy('client_id')
            ->limit(500)->get();

        $months = BillingClaimAudit::query()->selectRaw("{$monthExpr} m")->whereNotNull('billing_period')
            ->groupBy('m')->orderByDesc('m')->limit(18)->pluck('m');
        $counts = BillingClaimAudit::query()->when($month, fn ($x) => $x->whereRaw("{$monthExpr} = ?", [$month]))
            ->selectRaw('claim_status s, count(*) n')->groupBy('s')->pluck('n', 's');

        return response()->view('pages.billing-status.index', [
            'title' => 'Invoice status',
            'rows' => $rows, 'months' => $months, 'counts' => $counts,
            'month' => $month, 'status' => $status, 'q' => $q, 'labels' => self::LABELS,
        ]);
    }
}
