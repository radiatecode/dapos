<?php

namespace DA\Inventory\Http\Requests\Api\V1\Report;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SalesSummaryRequest extends FormRequest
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
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('month')) {
                    return;
                }

                $month = $this->input('month');

                if (! is_string($month) || $month === '') {
                    return;
                }

                $parsed = $this->parsedMonth($month);

                if (! $parsed instanceof CarbonImmutable) {
                    $validator->errors()->add('month', 'Choose a valid month.');

                    return;
                }

                if ($parsed->greaterThan(CarbonImmutable::today()->startOfMonth())) {
                    $validator->errors()->add('month', 'Choose a month that has started.');
                }
            },
        ];
    }

    public function month(): CarbonImmutable
    {
        $month = $this->validated('month');

        if (! is_string($month) || $month === '') {
            return CarbonImmutable::today()->startOfMonth();
        }

        return $this->parsedMonth($month) ?? CarbonImmutable::today()->startOfMonth();
    }

    private function parsedMonth(string $month): ?CarbonImmutable
    {
        $parts = explode('-', $month);

        if (count($parts) !== 2) {
            return null;
        }

        $year = (int) $parts[0];
        $monthNumber = (int) $parts[1];

        if (! checkdate($monthNumber, 1, $year)) {
            return null;
        }

        return CarbonImmutable::create($year, $monthNumber, 1)?->startOfMonth();
    }
}
