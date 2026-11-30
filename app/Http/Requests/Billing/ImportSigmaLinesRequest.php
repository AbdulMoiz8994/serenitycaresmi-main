<?php

namespace App\Http\Requests\Billing;

use App\Models\BillingClaimAudit;
use Illuminate\Foundation\Http\FormRequest;

class ImportSigmaLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', BillingClaimAudit::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:5000'],
            'lines.*.client' => ['nullable', 'string', 'max:255'],
            'lines.*.client_name' => ['nullable', 'string', 'max:255'],
            'lines.*.amount' => ['nullable', 'numeric'],
            'lines.*.line_amount' => ['nullable', 'numeric'],
            'lines.*.gross_amount' => ['nullable', 'numeric'],
            'lines.*.claim' => ['nullable', 'string', 'max:255'],
            'lines.*.invoice_number' => ['nullable', 'string', 'max:255'],
            'lines.*.claim_number' => ['nullable', 'string', 'max:255'],
            'lines.*.period' => ['nullable', 'string', 'max:255'],
            'lines.*.svc_start' => ['nullable', 'string', 'max:64'],
            'lines.*.svc_end' => ['nullable', 'string', 'max:64'],
            'lines.*.reference' => ['nullable', 'string', 'max:255'],
            'lines.*.document_id' => ['nullable', 'string', 'max:255'],
            'lines.*.check_eft_no' => ['nullable', 'string', 'max:255'],
            'lines.*.paid_on' => ['nullable', 'string', 'max:64'],
            'lines.*.check_eft_date' => ['nullable', 'string', 'max:64'],
            'lines.*.hours' => ['nullable', 'numeric'],
            'lines.*.paid_hours' => ['nullable', 'numeric'],
        ];
    }
}
