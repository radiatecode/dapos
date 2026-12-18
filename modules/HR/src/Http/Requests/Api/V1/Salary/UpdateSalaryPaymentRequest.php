<?php

namespace DA\HR\Http\Requests\Api\V1\Salary;

use DA\HR\DTO\Salary\UpdateSalaryPaymentDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSalaryPaymentRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'gt:0'],
            'deducted_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'paid_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'The amount field is required.',
            'amount.gt' => 'The amount field must be greater than 0.',
            'paid_on.required' => 'The paid on field is required.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->input('note') === '') {
            $merge['note'] = null;
        }

        if ($this->input('deducted_days') === '') {
            $merge['deducted_days'] = null;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): UpdateSalaryPaymentDTO
    {
        $data = $this->validated();

        return new UpdateSalaryPaymentDTO(
            amount: number_format((float) $data['amount'], 4, '.', ''),
            paidOn: $data['paid_on'],
            note: $data['note'] ?? null,
            deductedDays: isset($data['deducted_days']) ? (int) $data['deducted_days'] : null,
        );
    }
}
