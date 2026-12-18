<?php

namespace DA\HR\Http\Requests\Api\V1\Report;

use DA\HR\DTO\Report\SalaryReportFilterDTO;
use DA\HR\Enums\SalaryCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SalaryReportRequest extends FormRequest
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
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'cycle' => ['nullable', Rule::enum(SalaryCycle::class)],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'week' => ['nullable', 'integer', 'between:1,5'],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', Rule::when($this->filled('period_from'), ['after_or_equal:period_from'])],
            'paid_from' => ['nullable', 'date'],
            'paid_to' => ['nullable', 'date', Rule::when($this->filled('paid_from'), ['after_or_equal:paid_from'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cycle.enum' => 'The selected cycle is invalid.',
            'period_to.after_or_equal' => 'The period end must be on or after the period start.',
            'paid_to.after_or_equal' => 'The paid end must be on or after the paid start.',
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 15);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (! $this->has('per_page') && $this->filled('limit')) {
            $merge['per_page'] = $this->input('limit');
        }

        foreach (['user_id', 'cycle', 'year', 'month', 'week', 'period_from', 'period_to', 'paid_from', 'paid_to'] as $field) {
            if ($this->input($field) === '') {
                $merge[$field] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): SalaryReportFilterDTO
    {
        $validated = $this->validated();

        return new SalaryReportFilterDTO(
            periodFrom: isset($validated['period_from']) ? Carbon::parse($validated['period_from'])->toDateString() : null,
            periodTo: isset($validated['period_to']) ? Carbon::parse($validated['period_to'])->toDateString() : null,
            paidFrom: isset($validated['paid_from']) ? Carbon::parse($validated['paid_from'])->toDateString() : null,
            paidTo: isset($validated['paid_to']) ? Carbon::parse($validated['paid_to'])->toDateString() : null,
            userId: isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            cycle: isset($validated['cycle']) ? SalaryCycle::from($validated['cycle']) : null,
            year: isset($validated['year']) ? (int) $validated['year'] : null,
            month: isset($validated['month']) ? (int) $validated['month'] : null,
            week: isset($validated['week']) ? (int) $validated['week'] : null,
        );
    }
}
