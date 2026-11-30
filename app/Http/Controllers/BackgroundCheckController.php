<?php

namespace App\Http\Controllers;

use App\Models\BackgroundCheckRun;
use App\Models\Employee;
use App\Services\BackgroundCheckStatus;
use App\Support\CaregiverStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Agency-wide Background Checks page (VELORA, Sep 2026).
 *
 * Two lists: ACTIVE caregivers (serving at least one active client) and PENDING
 * caregivers (onboarding, or assigned only to a client who isn't active yet).
 * Everyone else is inactive and not monitored. The rules for each check live
 * in App\Services\BackgroundCheckStatus.
 */
class BackgroundCheckController extends Controller
{
    public const FILTERS = ['all', 'flag', 'champs', 'ichat', 'sam', 'oig', 'nsopw', 'cleared'];

    public function index(BackgroundCheckStatus $status)
    {
        $this->authorize('viewAny', Employee::class);

        return view('pages.background-checks.index', [
            'title' => 'Background Checks',
            'rows' => $this->rows($status),
            'monthly' => $this->monthlyStatus(),
        ]);
    }

    /** CSV of one tab + filter — the page's report. */
    public function export(Request $request, BackgroundCheckStatus $status)
    {
        $this->authorize('viewAny', Employee::class);

        $g = in_array($request->query('g'), ['active', 'pending'], true) ? $request->query('g') : 'active';
        $f = in_array($request->query('f'), self::FILTERS, true) ? $request->query('f') : 'all';

        $rows = collect($this->rows($status))
            ->where('group', $g)
            ->filter(function ($r) use ($f) {
                if ($f === 'all') {
                    return true;
                }
                if ($f === 'cleared') {
                    return $r['cleared'];
                }
                if ($f === 'ichat') {
                    return in_array('ichat', $r['missing'], true) || $r['ichat_due'];
                }

                return in_array($f, $r['missing'], true);
            })
            ->values();

        $filename = 'background-checks-'.$g.($f !== 'all' ? '-'.$f : '').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Caregiver', 'List', 'Caregiver status', 'Clients', 'CHAMPS', 'CHAMPS Provider ID', 'CHAMPS association date', 'ICHAT', 'ICHAT valid to', 'SAM.gov', 'OIG', 'Sex-offender registry', 'Open flag', 'Flag review by', 'Missing', 'Fully cleared']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['name'],
                    ucfirst($r['group']),
                    $r['status'],
                    implode('; ', $r['client_names']),
                    $r['champs']['label'],
                    $r['champs']['pid'] ?? '',
                    $r['champs']['assoc'] ?? '',
                    $r['ichat']['label'],
                    $r['ichat']['valid_to'] ?? '',
                    $r['sam']['label'],
                    $r['oig']['label'],
                    $r['nsopw']['label'],
                    $r['flag'] ? $r['flag']['label'].' · since '.$r['flag']['on'] : '',
                    $r['flag']['review_by'] ?? '',
                    implode(', ', array_map(fn ($k) => BackgroundCheckStatus::NAMES[$k] ?? $k, $r['missing'])),
                    $r['cleared'] ? 'Yes' : 'No',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** @return array<int, array<string, mixed>> */
    protected function rows(BackgroundCheckStatus $status): array
    {
        $today = now()->startOfDay();

        $caregivers = Employee::where('position', 'Caregiver')
            ->with(['backgroundChecks', 'clients:id,first_name,last_name,status'])
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        $out = [];
        foreach ($caregivers as $c) {
            $norm = CaregiverStatus::normalize($c);
            if (in_array($norm, ['Inactive', 'On Leave'], true)) {
                continue;
            }

            $activeClients = $c->clients->filter(fn ($x) => strtolower((string) $x->status) === 'active');
            $pendingClients = $c->clients->filter(fn ($x) => strtolower((string) $x->status) === 'pending');

            if ($norm === 'Pending') {
                $group = 'pending';
            } elseif ($activeClients->isNotEmpty()) {
                $group = 'active';
            } elseif ($pendingClients->isNotEmpty()) {
                $group = 'pending';
            } else {
                continue; // no client = inactive, not monitored
            }

            $assigned = $activeClients->count() + $pendingClients->count();
            $s = $status->evaluate($c, $today, $assigned > 0);

            if ($group === 'pending') {
                $why = $norm === 'Pending'
                    ? 'Onboarding'.($assigned ? ' · assigned to '.$c->clients->map(fn ($x) => trim($x->first_name.' '.$x->last_name))->take(2)->implode(', ') : ' · no client yet')
                    : 'Client '.$pendingClients->map(fn ($x) => trim($x->first_name.' '.$x->last_name))->take(2)->implode(', ').' is pending';
            } else {
                $why = $activeClients->count().' active client'.($activeClients->count() === 1 ? '' : 's');
            }

            $out[] = $s + [
                'id' => $c->id,
                'name' => trim($c->first_name.' '.$c->last_name) ?: 'Caregiver #'.$c->id,
                'initials' => strtoupper(mb_substr($c->first_name ?: 'C', 0, 1).mb_substr($c->last_name ?: '', 0, 1)),
                'photo' => $c->photoUrl(),
                'group' => $group,
                'status' => $c->status ?: $norm,
                'hold' => $norm === 'On Hold',
                'why' => $why,
                'assigned' => $assigned,
                'client_names' => $c->clients->map(fn ($x) => trim($x->first_name.' '.$x->last_name).' ('.$x->status.')')->values()->all(),
                'url' => url('/caregivers/'.$c->id.'?tab=checks'),
                'pid_value' => $s['champs']['pid'],
                'assoc_value' => optional($c->champs_association_date)->format('Y-m-d'),
            ];
        }

        return $out;
    }

    /**
     * This month's automatic screening: did it run, and did results come back?
     *
     * @return array<string, mixed>
     */
    protected function monthlyStatus(): array
    {
        $monthStart = now()->startOfMonth();
        $types = BackgroundCheckStatus::MONTHLY;

        $lastResult = BackgroundCheckRun::whereIn('type', $types)->whereIn('status', ['Clear', 'Flagged'])->max('run_date');
        $lastResult = $lastResult ? Carbon::parse($lastResult) : null;
        $ranThisMonth = BackgroundCheckRun::whereIn('type', $types)->where('run_date', '>=', $monthStart->toDateString())->exists();
        $resultsThisMonth = $lastResult && $lastResult->gte($monthStart);

        $state = $resultsThisMonth ? 'ok' : ($ranThisMonth ? 'waiting' : (now()->day >= 2 ? 'missed' : 'ok'));

        return [
            'state' => $state,
            'missed' => $state !== 'ok',
            'last' => $lastResult?->format('M j, Y'),
            'month' => $monthStart->format('M j'),
            'next' => now()->startOfMonth()->addMonthNoOverflow()->format('M j'),
        ];
    }
}
