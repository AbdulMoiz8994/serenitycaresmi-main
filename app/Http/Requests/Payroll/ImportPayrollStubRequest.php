<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ImportPayrollStubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', \App\Models\PayRecord::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
            'paycheck_id' => ['nullable', 'string', 'max:191'],
            'pay_record_id' => ['nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! $this->filled('paycheck_id') && ! $this->filled('pay_record_id')) {
                $v->errors()->add('paycheck_id', 'Provide paycheck_id or pay_record_id.');
            }
        });
    }
}
