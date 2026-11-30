<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ImportPayrollStubsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', \App\Models\PayRecord::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:300'],
            'files.*' => ['file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
            /** Optional 1:1 map — same order/length as files */
            'paycheck_ids' => ['nullable', 'array'],
            'paycheck_ids.*' => ['nullable', 'string', 'max:191'],
            'pay_record_ids' => ['nullable', 'array'],
            'pay_record_ids.*' => ['nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $files = $this->file('files');
            $count = is_array($files) ? count($files) : 0;
            if ($count < 1) {
                return;
            }

            if ($this->has('paycheck_ids')) {
                $ids = $this->input('paycheck_ids', []);
                if (! is_array($ids) || count($ids) !== $count) {
                    $v->errors()->add('paycheck_ids', 'paycheck_ids must be an array with the same length as files.');
                }
            }

            if ($this->has('pay_record_ids')) {
                $ids = $this->input('pay_record_ids', []);
                if (! is_array($ids) || count($ids) !== $count) {
                    $v->errors()->add('pay_record_ids', 'pay_record_ids must be an array with the same length as files.');
                }
            }

            if ($this->has('paycheck_ids') && $this->has('pay_record_ids')) {
                $v->errors()->add('paycheck_ids', 'Send paycheck_ids or pay_record_ids, not both.');
            }
        });
    }
}
