<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Stage pay stub PDF(s) under storage/app/payroll-imports/paystubs
 * so a later CSV/JSON import can resolve pdf_path.
 *
 * Single:  file + relative_path
 * Multiple: files[] + relative_paths[] (same order/length)
 */
class ImportPayrollStubLibraryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', \App\Models\PayRecord::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
            'relative_path' => ['nullable', 'string', 'max:500'],
            'files' => ['nullable', 'array', 'min:1', 'max:300'],
            'files.*' => ['file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
            'relative_paths' => ['nullable', 'array'],
            'relative_paths.*' => ['required', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $single = $this->hasFile('file');
            $multi = is_array($this->file('files')) && count($this->file('files')) > 0;

            if (! $single && ! $multi) {
                $v->errors()->add('file', 'Provide file (+ relative_path) or files[] (+ relative_paths[]).');

                return;
            }

            if ($single && $multi) {
                $v->errors()->add('file', 'Send either a single file or files[], not both.');

                return;
            }

            if ($single && ! $this->filled('relative_path')) {
                $v->errors()->add('relative_path', 'relative_path is required when uploading a single file.');
            }

            if ($multi) {
                $paths = $this->input('relative_paths', []);
                if (! is_array($paths) || count($paths) !== count($this->file('files'))) {
                    $v->errors()->add('relative_paths', 'relative_paths must be an array with the same length as files.');
                }
            }
        });
    }
}
