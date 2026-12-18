<?php

namespace DA\HR\Http\Requests\Api\V1\Salary;

use DA\HR\Enums\SalaryCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewSalaryPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cycle' => ['required', Rule::enum(SalaryCycle::class)],
            'date' => ['required_if:cycle,daily', 'nullable', 'date'],
            'year' => ['required_if:cycle,weekly,monthly', 'nullable', 'integer', 'between:2000,2100'],
            'month' => ['required_if:cycle,weekly,monthly', 'nullable', 'integer', 'between:1,12'],
            'week' => ['required_if:cycle,weekly', 'nullable', 'integer', 'between:1,5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cycle.required' => 'The cycle field is required.',
            'date.required_if' => 'The date field is required.',
            'year.required_if' => 'The year field is required.',
            'month.required_if' => 'The month field is required.',
            'week.required_if' => 'The week field is required.',
        ];
    }

    public function cycle(): SalaryCycle
    {
        return SalaryCycle::from($this->validated('cycle'));
    }
}
