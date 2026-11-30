<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Support\CaregiverApplication;
use Illuminate\Http\Request;

/** Saves the "Forms details" card on the caregiver Personal tab (Sep 2026). */
class CaregiverApplicationController extends Controller
{
    public function update(Request $request, int $id)
    {
        $caregiver = Employee::findOrFail($id);
        $caregiver->update(['application_details' => CaregiverApplication::clean($request->input('application', []))]);

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'personal'])
            ->with('success', 'Forms details saved.');
    }
}
