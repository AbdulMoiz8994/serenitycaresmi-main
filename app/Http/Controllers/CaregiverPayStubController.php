<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\DocumentStorageService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Manual upload of past pay stubs onto a caregiver's chart — e.g. stubs from
 * AccountantsWorld / Payroll Relief issued before Velora, which have no pay
 * record in the system. Files land in the caregiver's "Pay & Payroll" folder
 * (type "Pay stub") and list on the Pay tab. No pay records are created, so
 * payroll and billing math is untouched.
 */
class CaregiverPayStubController extends Controller
{
    public function store(Request $request, $id, DocumentStorageService $storage)
    {
        $caregiver = Employee::withoutGlobalScopes()->where('position', 'Caregiver')->findOrFail($id);
        $this->authorize('viewCaregiver', $caregiver);

        $data = $request->validate([
            'pay_date' => ['required', 'date', 'before_or_equal:today'],
            'period' => ['nullable', 'string', 'max:60'],
            'gross' => ['nullable', 'numeric', 'min:0'],
            'net' => ['nullable', 'numeric', 'min:0'],
            'stubs' => ['required', 'array', 'min:1', 'max:12'],
            'stubs.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'stubs.required' => 'Choose at least one pay stub file.',
            'stubs.*.mimes' => 'Pay stubs must be PDF, JPG or PNG.',
        ]);

        $name = trim($caregiver->first_name.' '.$caregiver->last_name);
        $when = $data['period'] ?? null ?: Carbon::parse($data['pay_date'])->format('M j, Y');
        $amounts = array_filter([
            isset($data['gross']) ? 'gross $'.number_format((float) $data['gross'], 2) : null,
            isset($data['net']) ? 'net $'.number_format((float) $data['net'], 2) : null,
        ]);
        $files = $request->file('stubs');
        $n = 0;
        foreach ($files as $k => $file) {
            $label = 'Pay stub — '.$when.(count($files) > 1 ? ' ('.($k + 1).')' : '').' — '.$name
                .' · paid '.Carbon::parse($data['pay_date'])->format('M j, Y')
                .($amounts ? ' · '.implode(', ', $amounts) : '');
            $doc = $storage->storeUploadedFile($file, $caregiver, $label, 'Pay & Payroll', 'Pay stub');
            $doc->update(['folder' => 'pay']);
            $n++;
        }

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'pay'])
            ->with('success', $n.' pay '.($n === 1 ? 'stub' : 'stubs').' uploaded to '.$name.'\'s Pay & Payroll folder.');
    }
}
