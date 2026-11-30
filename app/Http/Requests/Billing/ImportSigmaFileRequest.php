<?php

namespace App\Http\Requests\Billing;

use App\Models\BillingClaimAudit;
use Illuminate\Foundation\Http\FormRequest;

class ImportSigmaFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', BillingClaimAudit::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
            'statement' => ['sometimes', 'nullable', 'file', 'mimes:pdf', 'max:20480'],
            'document_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'check_eft_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'check_eft_date' => ['sometimes', 'nullable', 'date'],
            'check_eft_amount' => ['sometimes', 'nullable', 'numeric'],
        ];
    }
}
