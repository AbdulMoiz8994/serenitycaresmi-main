<?php

namespace App\Http\Controllers;

use App\Models\CareDetail;
use App\Services\Evv\EvvRuleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Set how EVV is measured for a client's authorization (per client / insurance). */
class EvvRuleController extends Controller
{
    public function update(Request $request, int $id, CareDetail $careDetail)
    {
        abort_unless((int) $careDetail->client_id === $id, 404);
        $days = array_keys(EvvRuleService::WEEKDAYS);
        $data = $request->validate([
            'evv_rule' => 'nullable|in:default,'.implode(',', array_keys(EvvRuleService::RULES)),
            'required_days_per_week' => 'nullable|integer|min:1|max:7',
            'evv_set_days' => 'nullable|array',
            'evv_set_days.*' => 'in:'.implode(',', $days),
            'evv_day_units' => 'nullable|array',
            'evv_day_units.*' => 'nullable|numeric|min:0|max:96',
        ]);
        $rule = ($data['evv_rule'] ?? 'default') === 'default' ? null : $data['evv_rule'];
        if ($rule === 'set_days' && empty($data['evv_set_days'])) {
            return back()->with('warning', 'Pick at least one set day.');
        }

        $units = [];
        foreach ((array) ($data['evv_day_units'] ?? []) as $d => $u) {
            if (in_array($d, $days, true) && is_numeric($u) && (float) $u > 0) {
                $units[$d] = round((float) $u, 2);
            }
        }
        if ($rule === 'day_units' && ! $units) {
            return back()->with('warning', 'Enter the units for at least one day.');
        }

        $careDetail->evv_rule = $rule;
        $careDetail->evv_set_days = $rule === 'set_days' ? array_values($data['evv_set_days']) : null;
        if (Schema::hasColumn('care_details', 'evv_day_units')) {
            // Keep the day-units map even if another rule is picked, so switching back doesn't lose it.
            if ($rule === 'day_units' || $units) {
                $careDetail->evv_day_units = $units ? json_encode($units) : null;
            }
        }
        if ($rule === 'days_per_week' && ! empty($data['required_days_per_week'])) {
            $careDetail->required_days_per_week = (int) $data['required_days_per_week'];
        }
        $careDetail->save();

        return redirect()->route('clients.show', ['id' => $id, 'tab' => 'authorization'])->with('success', 'EVV rule saved.');
    }
}
