<?php

namespace DA\HR\Http\Requests\Api\V1\Salary;

use DA\HR\DTO\Salary\SalaryBulkPaymentDTO;
use DA\HR\Enums\SalaryCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryBulkPaymentRequest extends FormRequest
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
        $paidOn = $this->isMethod('post') ? ['required', 'date'] : ['nullable', 'date'];
        $employees = $this->isMethod('post') ? ['required', 'array', 'min:1'] : ['nullable', 'array'];

        return [
            'cycle' => ['required', Rule::enum(SalaryCycle::class)],
            'date' => ['required_if:cycle,daily', 'nullable', 'date'],
            'year' => ['required_unless:cycle,daily', 'nullable', 'integer', 'between:2000,2100'],
            'month' => ['required_unless:cycle,daily', 'nullable', 'integer', 'between:1,12'],
            'week' => ['required_if:cycle,weekly', 'nullable', 'integer', 'between:1,5'],
            'paid_on' => $paidOn,
            'employees' => $employees,
            'employees.*.user_id' => ['required', 'integer'],
            'employees.*.amount' => ['nullable', 'numeric', 'gt:0'],
            'employees.*.deducted_days' => ['nullable', 'integer', 'min:0'],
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
            'year.required_unless' => 'The year field is required.',
            'month.required_unless' => 'The month field is required.',
            'week.required_if' => 'The week field is required.',
            'paid_on.required' => 'The paid on field is required.',
            'employees.required' => 'Select at least one employee.',
            'employees.min' => 'Select at least one employee.',
            'employees.*.amount.gt' => 'The amount field must be greater than 0.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $employees = $this->input('employees');

        if (! is_array($employees)) {
            return;
        }

        foreach ($employees as $index => $employee) {
            if (! is_array($employee)) {
                continue;
            }

            if (($employee['amount'] ?? null) === '') {
                $employees[$index]['amount'] = null;
            }

            if (! isset($employee['deducted_days']) || $employee['deducted_days'] === '' || $employee['deducted_days'] === null) {
                $employees[$index]['deducted_days'] = 0;
            }
        }

        $this->merge(['employees' => $employees]);
    }

    public function toDTO(): SalaryBulkPaymentDTO
    {
        $data = $this->validated();
        $employees = [];

        foreach ($data['employees'] ?? [] as $employee) {
            $employees[] = [
                'user_id' => (int) $employee['user_id'],
                'amount' => isset($employee['amount']) ? number_format((float) $employee['amount'], 4, '.', '') : null,
                'deducted_days' => (int) ($employee['deducted_days'] ?? 0),
            ];
        }

        return new SalaryBulkPaymentDTO(
            cycle: SalaryCycle::from($data['cycle']),
            date: $data['date'] ?? null,
            year: isset($data['year']) ? (int) $data['year'] : null,
            month: isset($data['month']) ? (int) $data['month'] : null,
            week: isset($data['week']) ? (int) $data['week'] : null,
            paidOn: $data['paid_on'] ?? null,
            employees: $employees,
        );
    }
}
