<?php

namespace DA\HR\Http\Requests\Api\V1\Department;

use DA\HR\DTO\Department\DepartmentDTO;
use DA\HR\Enums\RecordStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepartmentRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'name')->where(
                    fn ($query) => $query->where('tenant_id', $tenantId),
                ),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(RecordStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The name field is required.',
            'name.unique' => 'The name has already been taken.',
            'status.required' => 'The status field is required.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $merge['name'] = trim($this->string('name')->toString());
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $description = trim($this->string('description')->toString());
            $merge['description'] = $description === '' ? null : $description;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): DepartmentDTO
    {
        $data = $this->validated();

        return new DepartmentDTO(
            name: $data['name'],
            description: $data['description'] ?? null,
            status: RecordStatus::from((int) $data['status']),
        );
    }
}
