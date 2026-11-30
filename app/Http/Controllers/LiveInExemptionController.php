<?php

namespace App\Http\Controllers;

use App\Models\CaregiverAssignment;
use App\Services\Evv\LiveInExemptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Live-in exemption actions from Compliance & Documents → Live-in exemptions. */
class LiveInExemptionController extends Controller
{
    public function __construct(protected LiveInExemptionService $svc) {}

    protected function pair(int $assignment): CaregiverAssignment
    {
        $a = CaregiverAssignment::with(['client.contacts', 'employee'])->findOrFail($assignment);
        abort_unless($a->client && $a->employee, 404);
        $this->authorize('update', $a->client);

        return $a;
    }

    protected function back()
    {
        return redirect()->route('compliance', ['section' => 'livein']);
    }

    public function approve(Request $request, int $assignment)
    {
        $a = $this->pair($assignment);
        $data = $request->validate([
            'approved_on' => 'required|date|before_or_equal:today',
            'renew_on' => 'nullable|date|after:approved_on',
            'approval' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $renew = ! empty($data['renew_on']) ? Carbon::parse($data['renew_on']) : null;
        $this->svc->approve($a, Carbon::parse($data['approved_on']), $renew, $request->file('approval'));
        $a->refresh();

        return $this->back()->with('success', 'Approved. '.trim($a->employee->first_name.' '.$a->employee->last_name).' is EVV-exempt for '.trim($a->client->first_name.' '.$a->client->last_name).' until '.$a->exemption_renew_at->format('M j, Y').'.');
    }

    public function deny(Request $request, int $assignment)
    {
        $a = $this->pair($assignment);
        $data = $request->validate([
            'denied_on' => 'required|date|before_or_equal:today',
            'reason' => 'nullable|string|max:500',
        ]);
        $this->svc->deny($a, Carbon::parse($data['denied_on']), $data['reason'] ?? null);

        return $this->back()->with('success', 'Marked denied. The caregiver clocks in for every visit; EVV reminders stay on.');
    }

    public function followUp(Request $request, int $assignment)
    {
        $a = $this->pair($assignment);
        $r = $this->svc->followUp($a, auth()->id());

        return $this->back()->with($r['ok'] ? 'success' : 'warning', $r['message']);
    }

    public function confirm(Request $request, int $assignment)
    {
        $a = $this->pair($assignment);
        $this->svc->confirmLiveIn($a);

        return $this->back()->with('success', 'Marked as living together. Send the exemption request next; until it\'s approved the caregiver clocks in.');
    }

    public function notLiveIn(Request $request, int $assignment)
    {
        $a = $this->pair($assignment);
        $this->svc->notLiveIn($a);

        return $this->back()->with('success', 'Noted: not live-in. It won\'t be flagged again unless an address changes.');
    }
}
