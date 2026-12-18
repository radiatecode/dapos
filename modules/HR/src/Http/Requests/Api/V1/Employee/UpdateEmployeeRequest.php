<?php

namespace DA\HR\Http\Requests\Api\V1\Employee;

use DA\HR\DTO\Employee\EmployeeProfileDTO;
use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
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
        $tenantId = auth()->user()->tenant_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('tenant_id', $tenantId),
                ),
            ],
            'designation_id' => [
                'nullable',
                'integer',
                Rule::exists('designations', 'id')->where(
                    fn ($query) => $query->where('tenant_id', $tenantId),
                ),
            ],
            'joining_date' => ['nullable', 'date', 'required_with:resignation_date'],
            'resignation_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'employee_type' => ['required', Rule::enum(EmployeeType::class)],
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The name field is required.',
            'department_id.exists' => 'The selected department is invalid.',
            'designation_id.exists' => 'The selected designation is invalid.',
            'joining_date.required_with' => 'The joining date field is required when resignation date is present.',
            'resignation_date.after_or_equal' => 'The resignation date must be a date after or equal to the joining date.',
            'employee_type.required' => 'The employee type field is required.',
            'payment_type.required' => 'The payment type field is required.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['name', 'phone', 'address', 'city', 'state', 'zip', 'country'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $value = trim($this->string($field)->toString());
                $merge[$field] = $field === 'name' ? $value : ($value === '' ? null : $value);
            }
        }

        foreach (['department_id', 'designation_id'] as $field) {
            if ($this->input($field) === '' || $this->input($field) === null) {
                $merge[$field] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): EmployeeProfileDTO
    {
        $data = $this->validated();

        return new EmployeeProfileDTO(
            name: $data['name'],
            phone: $data['phone'] ?? null,
            address: $data['address'] ?? null,
            city: $data['city'] ?? null,
            state: $data['state'] ?? null,
            zip: $data['zip'] ?? null,
            country: $data['country'] ?? null,
            departmentId: isset($data['department_id']) ? (int) $data['department_id'] : null,
            designationId: isset($data['designation_id']) ? (int) $data['designation_id'] : null,
            joiningDate: $data['joining_date'] ?? null,
            resignationDate: $data['resignation_date'] ?? null,
            employeeType: EmployeeType::from((int) $data['employee_type']),
            paymentType: PaymentType::from((int) $data['payment_type']),
        );
    }
}
