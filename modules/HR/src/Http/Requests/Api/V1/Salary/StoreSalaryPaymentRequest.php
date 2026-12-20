<?php

namespace DA\HR\Http\Requests\Api\V1\Salary;

use DA\HR\DTO\Salary\SalaryPaymentDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreSalaryPaymentRequest extends FormRequest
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
            'user_id' => ['required', 'integer'],
            'date' => ['nullable', 'date'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'week' => ['nullable', 'integer', 'between:1,5'],
            'pay_by' => ['nullable', Rule::in(['month', 'week', 'range'])],
            'period_start' => ['nullable', 'date', 'required_if:pay_by,range'],
            'period_end' => ['nullable', 'date', 'required_if:pay_by,range', 'after_or_equal:period_start'],
            'paid_on' => ['required', 'date'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'deducted_days' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'The staff field is required.',
            'paid_on.required' => 'The paid on field is required.',
            'amount.gt' => 'The amount field must be greater than 0.',
            'deducted_days.min' => 'The deducted days cannot be less than 0.',
            'pay_by.in' => 'The selected pay by is invalid.',
            'period_start.required_if' => 'The period start field is required.',
            'period_end.required_if' => 'The period end field is required.',
            'period_end.after_or_equal' => 'The period end must be on or after the period start.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['date', 'note', 'pay_by', 'period_start', 'period_end'] as $field) {
            if ($this->input($field) === '') {
                $merge[$field] = null;
            }
        }

        foreach (['year', 'month', 'week', 'amount', 'deducted_days'] as $field) {
            if ($this->input($field) === '' || $this->input($field) === null) {
                $merge[$field] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): SalaryPaymentDTO
    {
        $data = $this->validated();

        return new SalaryPaymentDTO(
            userId: (int) $data['user_id'],
            date: $data['date'] ?? null,
            year: isset($data['year']) ? (int) $data['year'] : null,
            month: isset($data['month']) ? (int) $data['month'] : null,
            week: isset($data['week']) ? (int) $data['week'] : null,
            paidOn: $data['paid_on'],
            amount: isset($data['amount']) ? number_format((float) $data['amount'], 4, '.', '') : null,
            note: $data['note'] ?? null,
            deductedDays: (int) ($data['deducted_days'] ?? 0),
            payBy: $data['pay_by'] ?? null,
            periodStart: isset($data['period_start']) ? Carbon::parse($data['period_start'])->toDateString() : null,
            periodEnd: isset($data['period_end']) ? Carbon::parse($data['period_end'])->toDateString() : null,
        );
    }
}
