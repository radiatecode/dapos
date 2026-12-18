<?php

namespace DA\HR\DTO\Report;

use DA\HR\Models\SalaryPayment;
use DA\Inventory\Services\TenantNumberFormatter;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

class SalaryReportExportDTO extends Data
{
    /**
     * @param  array<string, string>  $filterLabels
     * @param  Collection<int, SalaryPayment>  $rows
     * @param  array{
     *     payment_count: int,
     *     total_amount: string,
     *     staff: list<array{user_id: int, name: string, department: string|null, designation: string|null, payment_count: int, total_amount: string}>
     * }  $totals
     */
    public function __construct(
        public string $businessName,
        public string $generatedAt,
        public TenantNumberFormatter $numbers,
        public array $filterLabels,
        public Collection $rows,
        public array $totals,
    ) {}

    public function fileName(string $extension): string
    {
        return 'salary-report-'.now()->format('Y-m-d-His').'.'.$extension;
    }
}
