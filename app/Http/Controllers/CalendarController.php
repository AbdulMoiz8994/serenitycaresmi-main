<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Task;
use App\Models\User;
use App\Services\Calendar\OfficeCalendarService;
use App\Services\HealthRiskAssessmentScheduler;
use App\Services\ReassessmentScheduler;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Office Calendar (Sep 28 2026) — replaces the Schedule tab in the sidebar.
 * Assessments, appointments, deadlines and payroll/billing dates; booked
 * visits only as an optional layer. See OfficeCalendarService.
 */
class CalendarController extends Controller
{
    public function __construct(protected OfficeCalendarService $cal) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Schedule::class);
        $user = auth()->user();
        if ($user->role === User::ROLE_EMPLOYEE) {
            return redirect()->route('schedule.index');
        }

        $canManage = $user->can('create', Schedule::class);
        $clients = $canManage
            ? Client::query()->whereNotIn('status', ['Discharged', 'Inactive'])->with('coverageType:id,name')
                ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'status', 'coverage_type_id'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'program' => $c->program_label === '—' ? '' : $c->program_label, 'status' => $c->status])->values()
            : collect();
        $caregivers = $canManage
            ? Employee::query()->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn ($e) => ['id' => $e->id, 'name' => trim($e->first_name.' '.$e->last_name)])->values()
            : collect();

        return view('pages.calendar.index', [
            'title' => 'Calendar',
            'layers' => OfficeCalendarService::LAYERS,
            'canManage' => $canManage,
            'clients' => $clients,
            'caregivers' => $caregivers,
            'today' => today()->toDateString(),
        ]);
    }

    public function events(Request $request)
    {
        $this->authorize('viewAny', Schedule::class);
        $from = $this->day($request->query('from')) ?? today()->startOfMonth()->subWeek();
        $to = $this->day($request->query('to')) ?? today()->endOfMonth()->addWeek();
        if ($from->diffInDays($to) > 120) {
            $to = $from->copy()->addDays(120);
        }

        return response()->json(['events' => $this->cal->events($from, $to)->values()]);
    }

    public function ical(Request $request)
    {
        $this->authorize('viewAny', Schedule::class);
        $events = $this->cal->events(today()->subDays(30), today()->addDays(120))
            ->reject(fn ($e) => ($e['layer'] ?? '') === 'visits');
        $esc = fn ($s) => addcslashes((string) $s, ",;\\");
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Valora//Office Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Valora — Office calendar'];
        foreach ($events as $e) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$e['id'].'@velora';
            $lines[] = 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z');
            if (! empty($e['start'])) {
                $s = Carbon::parse($e['date'].' '.$e['start']);
                $en = ! empty($e['end']) ? Carbon::parse($e['date'].' '.$e['end']) : $s->copy()->addHour();
                $lines[] = 'DTSTART:'.$s->format('Ymd\THis');
                $lines[] = 'DTEND:'.$en->format('Ymd\THis');
            } else {
                $d = Carbon::parse($e['date']);
                $lines[] = 'DTSTART;VALUE=DATE:'.$d->format('Ymd');
                $lines[] = 'DTEND;VALUE=DATE:'.$d->copy()->addDay()->format('Ymd');
            }
            $lines[] = 'SUMMARY:'.$esc($e['title']);
            if (! empty($e['src'])) {
                $lines[] = 'DESCRIPTION:'.$esc($e['src']);
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="velora-calendar.ics"',
        ]);
    }

    /** + Add to calendar */
    public function store(Request $request)
    {
        $this->authorize('create', Schedule::class);
        $v = $request->validate([
            'type' => ['required', 'in:assessment,reassessment,appointment,meeting,reminder,visit'],
            'title' => ['nullable', 'string', 'max:160'],
            'client_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'date' => ['required', 'date'],
            'start' => ['nullable', 'date_format:H:i'],
            'end' => ['nullable', 'date_format:H:i'],
            'done_by' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $client = ! empty($v['client_id']) ? Client::query()->findOrFail($v['client_id']) : null;
        $date = Carbon::parse($v['date']);

        if (in_array($v['type'], ['assessment', 'reassessment'], true)) {
            abort_unless($client, 422, 'Pick a client for an assessment.');
            $s = $v['type'] === 'assessment'
                ? $this->setAssessmentDate($client, $date)
                : $this->setReassessmentDate($client, $date, $request);
            if ($s) {
                $this->applyTime($s, $v['start'] ?? null, $v['end'] ?? null, $v['done_by'] ?? null, $v['notes'] ?? null);
            }

            return response()->json(['ok' => true, 'message' => ($v['type'] === 'assessment' ? 'Assessment' : 'Reassessment').' added for '.trim($client->first_name.' '.$client->last_name).' — the client\'s chart shows the same date.']);
        }

        if ($v['type'] === 'visit') {
            abort_unless($client && ! empty($v['employee_id']) && ! empty($v['start']) && ! empty($v['end']), 422, 'A visit needs a client, a caregiver and a start and end time.');
            Employee::query()->findOrFail($v['employee_id']);
        }

        $eventType = match ($v['type']) {
            'appointment' => Schedule::EVENT_FOLLOW_UP,
            'meeting' => Schedule::EVENT_INTERNAL,
            'visit' => Schedule::EVENT_CARE_VISIT,
            default => Schedule::EVENT_OTHER,
        };
        $title = trim((string) ($v['title'] ?? '')) ?: match ($v['type']) {
            'appointment' => 'Appointment',
            'meeting' => 'Office meeting',
            'visit' => 'Visit',
            default => 'Reminder',
        };
        $timed = ! empty($v['start']);
        Schedule::create([
            'client_id' => $client?->id,
            'employee_id' => $v['employee_id'] ?? null,
            'location_id' => $client?->location_id ?? session('selected_location_id'),
            'title' => $title,
            'description' => $v['notes'] ?? null,
            'event_type' => $eventType,
            'created_by' => auth()->id(),
            'date' => $date->toDateString(),
            'start_time' => $timed ? $v['start'].':00' : null,
            'end_time' => $timed && ! empty($v['end']) ? $v['end'].':00' : null,
            'all_day' => ! $timed,
            'status' => Schedule::STATUS_SCHEDULED,
            'metadata' => array_filter(['source' => 'calendar', 'layer' => $v['type'] === 'visit' ? 'visits' : 'appt', 'done_by' => $v['done_by'] ?? null]),
        ]);

        return response()->json(['ok' => true, 'message' => $title.' added to '.$date->format('D, M j').'.']);
    }

    /** Reschedule an item (assessments move the date on the client chart too). */
    public function move(Request $request, int $schedule)
    {
        $this->authorize('create', Schedule::class);
        $v = $request->validate([
            'date' => ['required', 'date'],
            'start' => ['nullable', 'date_format:H:i'],
            'end' => ['nullable', 'date_format:H:i'],
        ]);
        $s = Schedule::query()->findOrFail($schedule);
        $meta = (array) ($s->metadata ?? []);
        $kind = (string) ($meta['kind'] ?? '');
        abort_if(in_array($kind, ['hra_prep', 'reassessment_reminder'], true), 422, 'Prep and reminder dates follow the assessment — move the assessment instead.');
        $date = Carbon::parse($v['date']);

        if (in_array($kind, ['hra', 'reassessment'], true) && $s->client_id) {
            $client = Client::query()->findOrFail($s->client_id);
            $s = $kind === 'hra' ? $this->setAssessmentDate($client, $date) : $this->setReassessmentDate($client, $date, $request);
            if ($s) {
                $this->applyTime($s, $v['start'] ?? null, $v['end'] ?? null);
            }
        } else {
            $s->date = $date->toDateString();
            $s->start_at = null;
            $s->end_at = null;
            if (! empty($v['start'])) {
                $s->start_time = $v['start'].':00';
                $s->end_time = ! empty($v['end']) ? $v['end'].':00' : null;
                $s->all_day = false;
            } elseif ($request->boolean('all_day')) {
                $s->start_time = null;
                $s->end_time = null;
                $s->all_day = true;
            }
            $s->save();
        }

        return response()->json(['ok' => true, 'message' => 'Moved to '.$date->format('D, M j').'.']);
    }

    /** Mark an assessment / appointment done (closes the matching scheduler task). */
    public function done(Request $request, int $schedule)
    {
        $this->authorize('create', Schedule::class);
        $s = Schedule::query()->findOrFail($schedule);
        abort_if($s->event_type === Schedule::EVENT_CARE_VISIT, 422, 'Visits are completed by clocking out.');
        $s->status = Schedule::STATUS_COMPLETED;
        $meta = (array) ($s->metadata ?? []);
        $meta['done_at'] = now()->toIso8601String();
        $meta['done_by_user'] = auth()->user()?->name;
        $s->metadata = $meta;
        $s->save();

        if ($s->client_id) {
            Task::query()->where('client_id', $s->client_id)->where('title', $s->title)
                ->where('source', Task::SOURCE_SYSTEM)->where('status', '!=', Task::STATUS_DONE)
                ->whereDate('due_date', $s->date)
                ->update(['status' => Task::STATUS_DONE, 'completed_at' => now()]);
        }

        return response()->json(['ok' => true, 'message' => 'Marked done.']);
    }

    // ── helpers ───────────────────────────────────────────────────────────
    private function setAssessmentDate(Client $client, Carbon $date): ?Schedule
    {
        $client->update(['hra_date_received' => $date->toDateString()]);
        app(HealthRiskAssessmentScheduler::class)->sync($client->fresh());

        return Schedule::query()->where('client_id', $client->id)->where('metadata->kind', 'hra')->latest('id')->first();
    }

    private function setReassessmentDate(Client $client, Carbon $date, Request $request): ?Schedule
    {
        // Same as the chart's "log reassessment" (ClientController@updateReassessmentDate).
        $normalized = $date->toDateString();
        $history = collect($client->reassessment_history ?? []);
        if (! $history->contains(fn ($h) => ($h['date'] ?? null) === $normalized)) {
            $history->push(['date' => $normalized, 'logged_at' => now()->toIso8601String(), 'logged_by' => $request->user()?->name ?? 'System']);
        }
        $client->update(['reassessment_date' => $normalized, 'reassessment_history' => $history->sortBy('date')->values()->all()]);
        app(ReassessmentScheduler::class)->sync($client->fresh());

        return Schedule::query()->where('client_id', $client->id)->where('metadata->kind', 'reassessment')->latest('id')->first();
    }

    private function applyTime(Schedule $s, ?string $start, ?string $end, ?string $doneBy = null, ?string $notes = null): void
    {
        $meta = (array) ($s->metadata ?? []);
        if ($doneBy) {
            $meta['done_by'] = $doneBy;
        }
        $s->metadata = $meta;
        $s->start_at = null;
        $s->end_at = null;
        if ($start) {
            $s->start_time = $start.':00';
            $s->end_time = $end ? $end.':00' : null;
            $s->all_day = false;
        }
        if ($notes) {
            $s->description = $notes;
        }
        $s->save();
    }

    private function day($v): ?Carbon
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::parse($v) : null;
    }
}
