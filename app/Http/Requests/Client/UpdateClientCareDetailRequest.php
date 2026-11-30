<?php

namespace App\Http\Requests\Client;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;

class UpdateClientCareDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = Client::withoutGlobalScopes()->findOrFail($this->route('id'));

        // Editing an existing authorization uses the same right as adding one.
        return $this->user()->can('addCareDetail', $client);
    }

    /** The program this authorization is for — drives which rules apply. */
    protected function program(): string
    {
        $client = Client::withoutGlobalScopes()->find($this->route('id'));

        return $client?->program_label === 'DHS' ? 'DHS' : 'MICH';
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('task_schedule') && is_string($this->input('task_schedule'))) {
            $decoded = json_decode($this->input('task_schedule'), true);
            $this->merge(['task_schedule' => is_array($decoded) ? $decoded : []]);
        }
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->program() === 'DHS') {
            return [
                'start_date' => ['required', 'date'],
                'end_date' => ['nullable', 'date', 'after:start_date'],
                'task_schedule' => ['required', 'array', 'min:1'],
                'task_schedule.*.task' => ['required', 'string', 'max:100'],
                'task_schedule.*.minutes_per_day' => ['required', 'numeric', 'min:0', 'max:1440'],
                'task_schedule.*.count' => ['required', 'numeric', 'min:0', 'max:60'],
                'task_schedule.*.unit' => ['required', 'in:week,month'],
                'monthly_hours' => ['nullable', 'numeric', 'min:0'],
                'required_days_per_week' => ['nullable', 'integer', 'min:0', 'max:7'],
                'authorized_by' => ['nullable', 'string', 'max:255'],
                'section' => ['nullable', 'string'],
                'tab' => ['nullable', 'string'],
            ];
        }

        return [
            'billing_code' => ['required', 'string', 'max:20'],
            'authorization_number' => ['nullable', 'string', 'max:100'],
            'service_description' => ['nullable', 'string', 'max:255'],
            'billing_modifier' => ['nullable', 'string', 'max:50'],
            'total_units' => ['required', 'integer', 'min:0'],
            'units_basis' => ['nullable', 'string', 'in:weekly,period_total'],
            'units_per_period' => ['nullable', 'integer', 'min:0'],
            'frequency' => ['nullable', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after:start_date'],
            'diagnosis_code' => ['nullable', 'string', 'max:50'],
            'diagnosis_description' => ['nullable', 'string', 'max:255'],
            'diagnoses' => ['nullable', 'array'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:50'],
            'diagnoses.*.description' => ['nullable', 'string', 'max:255'],
            'authorized_by' => ['nullable', 'string', 'max:255'],
            // Present so the inline edit-panel can bounce back to the right tab/section.
            'section' => ['nullable', 'string'],
            'tab' => ['nullable', 'string'],
        ];
    }
}
