<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class ImportPayrollFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', \App\Models\PayRecord::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'preview' => ['sometimes', 'boolean'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
        ];
    }
}
