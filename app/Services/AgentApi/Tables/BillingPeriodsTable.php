<?php

namespace App\Services\AgentApi\Tables;

use App\Models\ComplianceForm;
use App\Models\Schedule;
use App\Models\Scopes\LocationScope;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * billing_periods: client_name, program, period, services_provided, compliance_call_verified,
 *                  evv_pct, verified_hours, payer, rate
 *
 * One row per client per month (last 12 months) rolled up from that month's care visits:
 * verified_hours = hours on completed visits, evv_pct = share of completed visits whose EVV
 * check passed, compliance_call_verified = the monthly certification was confirmed by the
 * wellness call (ComplianceForm status Verified).
 */
class BillingPeriodsTable extends AgentTable
{
    public function name(): string
    {
        return 'billing_periods';
    }

    public function columns(): array
    {
        return [
            'client_id', 'client_name', 'program', 'period', 'services_provided',
            'compliance_call_verified', 'evv_pct', 'verified_hours', 'payer', 'rate',
        ];
    }

    protected function build(AgentScope $scope): array
    {
        $clients = $this->clients($scope)->with('coverageType')->get()
            ->filter(fn ($c) => $scope->allowsProgram($this->program($c)))
            ->keyBy('id');

        if ($clients->isEmpty()) {
            return [];
        }

        $from = now()->subMonths(11)->startOfMonth();

        $visits = Schedule::query()
            ->withoutGlobalScope(LocationScope::class)
            ->where('schedules.organization_id', $scope->organizationId)
            ->whereIn('schedules.client_id', $clients->keys())
            ->where('schedules.event_type', Schedule::EVENT_CARE_VISIT)
            ->whereNotIn('schedules.status', [Schedule::STATUS_CANCELLED])
            ->where('schedules.date', '>=', $from->toDateString())
            ->where('schedules.date', '<=', now()->toDateString())
            ->get(['id', 'client_id', 'date', 'status', 'total_hours', 'evv_status']);

        $verified = ComplianceForm::query()
            ->where('organization_id', $scope->organizationId)
            ->whereIn('client_id', $clients->keys())
            ->where('status', ComplianceForm::STATUS_VERIFIED)
            ->where('period', '>=', $from->format('Y-m'))
            ->get(['client_id', 'period'])
            ->map(fn ($f) => $f->client_id.'|'.$f->period)
            ->flip();

        $rows = [];
        foreach ($visits->groupBy(fn (Schedule $s) => $s->client_id.'|'.$s->date->format('Y-m')) as $key => $group) {
            [$clientId, $period] = explode('|', $key);
            $client = $clients[(int) $clientId];
            $done = $group->where('status', Schedule::STATUS_COMPLETED);
            $evvOk = $done->filter(fn (Schedule $s) => $s->evv_status === true)->count();

            $rows[] = [
                'client_id' => $client->id,
                'client_name' => $this->clientName($client),
                'program' => $this->program($client),
                'period' => $period,
                'services_provided' => $this->yesNo($done->isNotEmpty()),
                'compliance_call_verified' => $this->yesNo($verified->has($key)),
                'evv_pct' => $done->isEmpty() ? 0 : (int) round(100 * $evvOk / $done->count()),
                'verified_hours' => round((float) $done->sum('total_hours'), 2),
                'payer' => (string) ($client->mco_name ?: $this->program($client)),
                'rate' => $client->billing_rate,
            ];
        }

        usort($rows, fn ($a, $b) => [$a['period'], $a['client_id']] <=> [$b['period'], $b['client_id']]);

        return $rows;
    }
}
