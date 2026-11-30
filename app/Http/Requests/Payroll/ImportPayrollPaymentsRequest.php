<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class ImportPayrollPaymentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', \App\Models\PayRecord::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'preview' => ['sometimes', 'boolean'],
            'payments' => ['required', 'array', 'min:1', 'max:2000'],
            'payments.*.paycheck_id' => ['nullable', 'string', 'max:191'],
            'payments.*.external_paycheck_id' => ['nullable', 'string', 'max:191'],
            'payments.*.payroll_employee_id' => ['nullable', 'string', 'max:64'],
            'payments.*.aw_employee_id' => ['nullable', 'string', 'max:64'],
            'payments.*.external_employee_id' => ['nullable', 'string', 'max:64'],
            'payments.*.employee_id' => ['nullable', 'integer'],
            'payments.*.employee_name' => ['nullable', 'string', 'max:191'],
            'payments.*.caregiver' => ['nullable', 'string', 'max:191'],
            'payments.*.client_id' => ['nullable', 'integer'],
            'payments.*.period_key' => ['nullable', 'string', 'max:7'],
            'payments.*.month' => ['nullable', 'string', 'max:32'],
            'payments.*.pay_period_start' => ['nullable', 'date'],
            'payments.*.pay_period_end' => ['nullable', 'date'],
            'payments.*.pay_date' => ['nullable', 'date'],
            'payments.*.paid_date' => ['nullable', 'date'],
            'payments.*.hours' => ['nullable', 'numeric', 'min:-744', 'max:744'],
            'payments.*.rate' => ['nullable', 'numeric', 'min:-1000', 'max:1000'],
            'payments.*.gross' => ['required', 'numeric', 'min:-100000', 'max:100000'],
            'payments.*.net' => ['nullable', 'numeric', 'min:-100000', 'max:100000'],
            'payments.*.payment_method' => ['nullable', 'string', 'max:40'],
            'payments.*.pay_method' => ['nullable', 'string', 'max:40'],
            'payments.*.check_number' => ['nullable', 'string', 'max:40'],
            'payments.*.check' => ['nullable', 'string', 'max:40'],
            'payments.*.earnings_detail' => ['nullable', 'string', 'max:2000'],
            'payments.*.flags' => ['nullable', 'string', 'max:500'],
            'payments.*.notes' => ['nullable', 'string', 'max:1000'],
            'payments.*.pdf_path' => ['nullable', 'string', 'max:500'],
        ];
    }
}
