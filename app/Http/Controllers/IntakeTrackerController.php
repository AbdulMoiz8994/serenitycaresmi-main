<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

/**
 * Intake Tracker (Clients → Pending) — the two small writes the tracker owns.
 * Everything else posts to the chart's existing endpoints (fax, eligibility,
 * PA request, onboarding step update), so behavior stays identical to the chart.
 */
class IntakeTrackerController extends Controller
{
    private function back()
    {
        return redirect()->route('clients.index', ['tab' => 'pending', 'view' => 'tracker']);
    }

    /** Add a note (same client_notes table the chart's Communications tab shows). */
    public function note(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $user = $request->user();

        $client->notes()->create([
            'organization_id' => $client->organization_id,
            'user_id' => $user?->id,
            'author_name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'Staff'),
            'body' => $data['body'],
            'category' => 'General',
            'is_pinned' => false,
        ]);

        return $this->back()->with('success', 'Note saved to '.trim($client->first_name.' '.$client->last_name).'\'s chart.');
    }

    /** Set or clear the assessment date. MICH uses the existing HRA date (and its calendar sync). */
    public function assessment(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate(['date' => ['nullable', 'date']]);
        $date = $data['date'] ?? null;
        $name = trim($client->first_name.' '.$client->last_name);

        // Same field (and calendar/task sync) the chart's Intake tab uses for both DHS and MICH.
        $client->update(['hra_date_received' => $date]);
        app(\App\Services\HealthRiskAssessmentScheduler::class)->sync($client->fresh());

        return $this->back()->with('success', $date
            ? 'Assessment for '.$name.' set to '.\Carbon\Carbon::parse($date)->format('D, M j').'.'
            : 'Assessment date cleared for '.$name.'.');
    }
}
