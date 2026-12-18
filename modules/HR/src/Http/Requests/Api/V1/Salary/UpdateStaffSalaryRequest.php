<?php

namespace DA\HR\Http\Requests\Api\V1\Salary;

use DA\HR\DTO\Salary\StaffSalaryDTO;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffSalaryRequest extends FormRequest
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
            'amount_mode' => ['required', Rule::enum(SalaryAmountMode::class)],
            'amount' => [
                Rule::excludeIf(fn (): bool => $this->input('amount_mode') !== SalaryAmountMode::Fixed->value),
                'required',
                'numeric',
                'gt:0',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cycle.required' => 'The cycle field is required.',
            'amount_mode.required' => 'The amount mode field is required.',
            'amount.required' => 'The amount field is required.',
            'amount.gt' => 'The amount field must be greater than 0.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => $this->boolean('is_active'),
            ]);
        }
    }

    public function toDTO(): StaffSalaryDTO
    {
        $data = $this->validated();

        return new StaffSalaryDTO(
            cycle: SalaryCycle::from($data['cycle']),
            amountMode: SalaryAmountMode::from($data['amount_mode']),
            amount: isset($data['amount']) ? number_format((float) $data['amount'], 4, '.', '') : null,
            isActive: $data['is_active'] ?? true,
        );
    }
}
