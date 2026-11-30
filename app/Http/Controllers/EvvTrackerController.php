<?php

namespace App\Http\Controllers;

use App\Models\CaregiverAssignment;
use App\Models\Schedule;
use App\Services\Evv\EvvReminderService;
use Illuminate\Http\Request;

/** Actions from Compliance › EVV (VELORA, Sep 28 2026). None of these touch billing or pay. */
class EvvTrackerController extends Controller
{
    /** Record why a visit needed a manual fix (HHAeXchange asks for a reason + note). */
    public function fix(Request $request, int $schedule)
    {
        $data = $request->validate([
            'reason' => 'required|string|max:120',
            'note' => 'required|string|max:500',
        ]);
        $v = Schedule::findOrFail($schedule);
        $meta = $this->meta($v);
        $meta['evv_fix'] = [
            'reason' => $data['reason'],
            'note' => $data['note'],
            'by' => $request->user()?->id,
            'by_name' => $request->user()?->name,
            'at' => now()->toDateTimeString(),
        ];
        $v->metadata = $v->hasCast('metadata') ? $meta : json_encode($meta);
        $v->save();

        return response()->json(['ok' => true, 'message' => 'Fix saved. It still counts as a manual edit for the state rate.']);
    }

    /** Let a visit over 8 hours count in full toward the pair's hours plan. */
    public function cap(Request $request, int $schedule)
    {
        $v = Schedule::findOrFail($schedule);
        $meta = $this->meta($v);
        $meta['evv_cap_ok'] = ['by' => $request->user()?->id, 'at' => now()->toDateTimeString()];
        $v->metadata = $v->hasCast('metadata') ? $meta : json_encode($meta);
        $v->save();

        return response()->json(['ok' => true, 'message' => 'Override approved. The full visit counts toward the plan.']);
    }

    /** Send the caregiver an app reminder now (outside the automatic ladder). */
    public function remind(CaregiverAssignment $assignment, EvvReminderService $reminders)
    {
        $status = $reminders->remindNow($assignment);

        return response()->json([
            'ok' => $status === 'sent',
            'message' => match ($status) {
                'sent' => 'Reminder sent in the caregiver app.',
                'no app account' => 'This caregiver has no app account yet, so no reminder could be sent.',
                default => 'The reminder could not be sent ('.$status.').',
            },
        ]);
    }

    protected function meta(Schedule $v): array
    {
        $m = $v->metadata;

        return is_array($m) ? $m : (json_decode((string) $m, true) ?: []);
    }

    /** Visit log for Compliance › EVV — same data as the old Visit Reports page. */
    public function visits(Request $request, \App\Services\VisitReportService $reports)
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->hasPermission('view_visit_reports') || $request->user()->hasPermission('edit_clients'), 403);
        $u = $request->user();
        $d = $reports->pageData($u->isSuperAdmin() ? null : $u->organization_id, $request);
        $backlog = collect($d['counters'])->firstWhere('key', 'needs_review')['value'] ?? null;

        return response()->json(['rows' => $d['rows'], 'caregivers' => $d['caregivers'], 'clients' => $d['clients'], 'can_manage' => (bool) $d['can_manage_visit_reports'], 'backlog' => $backlog]);
    }
}
