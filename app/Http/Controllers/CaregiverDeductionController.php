<?php

namespace App\Http\Controllers;

use App\Models\CaregiverDeduction;
use App\Services\Payroll\CaregiverDeductionService;
use Illuminate\Http\Request;

/** Office actions on hours a caregiver owes (from Billing, Payroll or the caregiver chart). */
class CaregiverDeductionController extends Controller
{
    public function __construct(protected CaregiverDeductionService $svc) {}

    public function repaid(Request $request, CaregiverDeduction $deduction)
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        if ($deduction->status !== CaregiverDeduction::STATUS_REPAYMENT_REQUESTED) {
            return back()->with('warning', 'That repayment is already closed.');
        }
        $this->svc->markRepaid($deduction, auth()->id(), $data['note'] ?? null);

        return back()->with('success', 'Repayment confirmed as received ('.$this->h($deduction->hours_owed).' hrs).');
    }

    public function toPayroll(Request $request, CaregiverDeduction $deduction)
    {
        if ($deduction->status !== CaregiverDeduction::STATUS_REPAYMENT_REQUESTED) {
            return back()->with('warning', 'Only an open repayment request can be switched.');
        }
        if (! $this->svc->caregiverActive($deduction->employee)) {
            return back()->with('warning', 'This caregiver is no longer active, so it can\'t come out of pay. Confirm the repayment or write it off.');
        }
        $this->svc->switchToPayroll($deduction, auth()->id());

        return back()->with('success', 'Switched: the hours will come off the caregiver\'s next payroll.');
    }

    public function writeOff(Request $request, CaregiverDeduction $deduction)
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        if (! $deduction->isActive()) {
            return back()->with('warning', 'That one is already closed.');
        }
        $this->svc->writeOff($deduction, auth()->id(), $data['note'] ?? null);

        return back()->with('success', 'Written off as a loss. Hours already taken from paid payroll stay taken.');
    }

    public function cancel(Request $request, CaregiverDeduction $deduction)
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        if (! $deduction->isActive()) {
            return back()->with('warning', 'That one is already closed.');
        }
        $this->svc->cancel($deduction, auth()->id(), $data['note'] ?? null);

        return back()->with('success', 'Cancelled. Any hours not yet paid out are given back.');
    }

    private function h($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    }
}
