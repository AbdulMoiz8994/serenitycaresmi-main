<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Schedule;
use App\Models\Scopes\LocationScope;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * evv_visits: caregiver_name, client_name, program, visit_date, scheduled_hours, clock_in,
 *             clock_out, exception_type, live_in, exemption_approved
 *
 * Care visits from the last 60 days up to today. DH-10 works out missing clock-in/out itself
 * from blank clock_in / clock_out; `exception_type` is only set for a finished visit whose EVV
 * check failed on clock-out (duration / location did not match the schedule).
 */
class EvvVisitsTable extends AgentTable
{
    private const WINDOW_DAYS = 60;

    public function name(): string
    {
        return 'evv_visits';
    }

    public function columns(): array
    {
        return [
            'schedule_id', 'client_id', 'caregiver_id', 'caregiver_name', 'client_name', 'program',
            'visit_date', 'scheduled_hours', 'clock_in', 'clock_out', 'exception_type', 'live_in', 'exemption_approved',
        ];
    }

    protected function build(AgentScope $scope): array
    {
        $clientIds = $this->clients($scope)->pluck('clients.id');

        return Schedule::query()
            ->withoutGlobalScope(LocationScope::class)
            ->where('schedules.organization_id', $scope->organizationId)
            ->whereIn('schedules.client_id', $clientIds)
            ->where('schedules.event_type', Schedule::EVENT_CARE_VISIT)
            ->whereNotIn('schedules.status', [Schedule::STATUS_CANCELLED])
            ->whereBetween('schedules.date', [now()->subDays(self::WINDOW_DAYS)->toDateString(), now()->toDateString()])
            ->with(['client.coverageType', 'employee'])
            ->orderBy('schedules.date')
            ->orderBy('schedules.id')
            ->get()
            ->filter(fn (Schedule $s) => $s->client && $scope->allowsProgram($this->program($s->client)))
            ->map(function (Schedule $s) {
                $finished = $s->actual_clock_in && $s->actual_clock_out;

                return [
                    'schedule_id' => $s->id,
                    'client_id' => $s->client_id,
                    'caregiver_id' => $s->employee_id,
                    'caregiver_name' => $this->caregiverName($s->employee),
                    'client_name' => $this->clientName($s->client),
                    'program' => $this->program($s->client),
                    'visit_date' => $this->date($s->date),
                    'scheduled_hours' => $this->scheduledHours($s),
                    'clock_in' => $s->actual_clock_in?->format('H:i') ?? '',
                    'clock_out' => $s->actual_clock_out?->format('H:i') ?? '',
                    'exception_type' => ($finished && $s->evv_status === false) ? 'schedule_mismatch' : '',
                    'live_in' => $this->yesNo((bool) ($s->employee?->live_in || $s->client->lives_with_caregiver)),
                    'exemption_approved' => strcasecmp((string) $s->client->live_in_exemption_status, 'Approved') === 0 ? 'yes' : '',
                ];
            })
            ->values()
            ->all();
    }

    private function scheduledHours(Schedule $s): float|string
    {
        if ($s->start_at && $s->end_at) {
            return round($s->start_at->diffInMinutes($s->end_at) / 60, 2);
        }

        if ($s->start_time && $s->end_time) {
            $start = Carbon::parse($s->start_time);
            $end = Carbon::parse($s->end_time);

            return round($start->diffInMinutes($end) / 60, 2);
        }

        return '';
    }
}
