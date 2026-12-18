<?php

namespace DA\Inventory\DTO\Report;

use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Services\TenantNumberFormatter;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

class SupplierRawPurchaseReportExportDTO extends Data
{
    /**
     * @param  array<string, string>  $filterLabels
     * @param  Collection<int, RawPurchase>  $rows
     * @param  array{total_payment: string, total_paid: string, total_due: string}  $totals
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
        return 'supplier-raw-purchase-report-'.now()->format('Y-m-d-His').'.'.$extension;
    }
}
