<?php

namespace App\Http\Controllers;

use App\Jobs\RunEligibilityChecksJob;
use App\Models\Client;
use App\Services\Eligibility\EligibilityProvider;
use App\Support\BillingRates;
use App\Support\ClientRegistryStatus;
use Illuminate\Http\Request;

/**
 * Eligibility — one page for every active client's insurance coverage: who is verified, who has a coverage
 * issue, who has never been checked, and a button to check one client or everyone at once.
 * Checks run through Claim.MD when its AccountKey is saved (otherwise Stedi); results are saved on the chart
 * and in the coverage log exactly like the chart's own "Verify eligibility".
 */
class EligibilityController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Client::class);

        $provider = EligibilityProvider::resolve();
        $all = $this->activeRows();

        $tab = in_array($request->query('tab'), ['issue', 'not_checked', 'active', 'error', 'no_payer', 'dhs'], true) ? $request->query('tab') : 'all';
        $program = in_array($request->query('program'), ['DHS', 'MICH', 'ICO'], true) ? $request->query('program') : null;
        $q = mb_strtolower(trim((string) $request->query('q')));

        $scoped = $all->when($program, fn ($c) => $c->where('program', $program))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['name'].' '.$r['payer']), $q)));

        $counts = ['all' => $scoped->count()];
        foreach (['issue', 'not_checked', 'active', 'error', 'no_payer', 'dhs'] as $key) {
            $counts[$key] = $scoped->where('state', $key)->count();
        }

        $rows = $scoped->when($tab !== 'all', fn ($c) => $c->where('state', $tab))
            ->sortBy(fn ($r) => [['issue' => 0, 'error' => 1, 'not_checked' => 2, 'no_payer' => 3, 'active' => 4, 'dhs' => 5][$r['state']] ?? 6, $r['name']])
            ->values();

        return view('pages.eligibility.index', [
            'title' => 'Eligibility',
            'rows' => $rows->take(500),
            'total_shown' => $rows->count(),
            'counts' => $counts,
            'tab' => $tab,
            'program' => $program,
            'q' => $request->query('q'),
            'provider' => EligibilityProvider::label($provider),
            'connected' => $provider !== null,
            'checkable' => $all->where('payer_id', '!=', '')->count(),
        ]);
    }

    public function check($id)
    {
        $client = Client::findOrFail($id);
        $this->authorize('update', $client);

        $provider = EligibilityProvider::resolve();
        if (! $provider) {
            return back()->with('warning', 'No eligibility service is connected — save the Claim.MD AccountKey in Settings → Credential Vault.');
        }

        $result = $provider->verify($client);

        if (! EligibilityProvider::wasChecked($result)) {
            return back()->with('warning', $client->first_name.' '.$client->last_name.': '.$result['message']);
        }

        $provider->applyToClient($client, $result, auth()->id());

        return back()->with($result['ok'] && ! $result['coverage_issue'] ? 'success' : 'warning', $client->first_name.' '.$client->last_name.': '.$result['message']);
    }

    public function checkAll(Request $request)
    {
        $this->authorize('viewAny', Client::class);

        $provider = EligibilityProvider::resolve();
        if (! $provider) {
            return back()->with('warning', 'No eligibility service is connected — save the Claim.MD AccountKey in Settings → Credential Vault.');
        }

        $only = $request->input('only') === 'not_checked';
        $ids = $this->activeRows()
            ->where('payer_id', '!=', '')
            ->when($only, fn ($c) => $c->where('state', 'not_checked'))
            ->pluck('id')->take(400)->values()->all();

        if ($ids === []) {
            return back()->with('warning', 'No clients to check — none has a plan with a payer ID on file.');
        }

        foreach (array_chunk($ids, 20) as $i => $chunk) {
            RunEligibilityChecksJob::dispatch($chunk, auth()->id())->delay(now()->addSeconds($i * 30));
        }

        return back()->with('success', 'Checking '.count($ids).' client'.(count($ids) === 1 ? '' : 's').' through '.EligibilityProvider::label($provider).'. Results appear here over the next few minutes — refresh the page.');
    }

    /**
     * One row per ACTIVE client (same "active" as the Authorizations page).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function activeRows()
    {
        return Client::with(['coverageType', 'statusRecord'])->get()
            ->filter(fn (Client $c) => ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? 'Active') === 'active')
            ->map(function (Client $c) {
                $isDhs = $c->program_label === 'DHS';
                // DHS (Home Help) is paid directly by MDHHS through Sigma — there is no insurance plan to check.
                $payerId = $isDhs ? '' : BillingRates::payerIdForMco($c->mco_name);

                return [
                    'id' => $c->id,
                    'name' => trim($c->first_name.' '.$c->last_name),
                    'program' => $c->program_display,
                    'payer' => $isDhs ? 'MDHHS · paid via Sigma' : ($c->mco_name ?: '—'),
                    'payer_id' => $payerId,
                    'has_member_id' => filled($c->health_plan_id ?: $c->member_id),
                    'state' => $isDhs ? 'dhs' : $this->state($c, $payerId),
                    'checked_at' => $c->eligibility_checked_at,
                    'source' => $c->eligibility_source,
                ];
            })->values();
    }

    protected function state(Client $c, string $payerId): string
    {
        if ($c->eligibility_checked_at) {
            if ($c->eligibility_coverage_issue) {
                return 'issue';
            }

            return strtolower((string) $c->eligibility_status) === 'active' ? 'active' : 'error';
        }

        return $payerId === '' ? 'no_payer' : 'not_checked';
    }
}
