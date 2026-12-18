<?php

namespace DA\Inventory\Actions\Report;

use DA\Admin\Models\Tenant;
use DA\Inventory\DTO\Report\RawPurchaseReportFilterDTO;
use DA\Inventory\DTO\Report\SupplierRawPurchaseReportExportDTO;
use DA\Inventory\Models\CurrencySetting;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;
use DA\Inventory\Services\TenantNumberFormatter;

class PrepareSupplierRawPurchaseReportExport
{
    public function handle(RawPurchaseReportFilterDTO $filters): SupplierRawPurchaseReportExportDTO
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::queries()->findById((int) auth()->user()->tenant_id);

        return new SupplierRawPurchaseReportExportDTO(
            businessName: (string) $tenant->name,
            generatedAt: now()->format('d M Y, h:i A'),
            numbers: TenantNumberFormatter::fromCurrencySetting(
                CurrencySetting::queries()->findForTenant(),
                (string) $tenant->currency,
            ),
            filterLabels: $this->filterLabels($filters),
            rows: RawPurchase::queries()->supplierReportRows($filters),
            totals: $this->totals(RawPurchase::queries()->reportTotals($filters)),
        );
    }

    /**
     * @param  array{total_amount: string, total_paid: string, total_due: string}  $totals
     * @return array{total_payment: string, total_paid: string, total_due: string}
     */
    private function totals(array $totals): array
    {
        return [
            'total_payment' => $totals['total_amount'],
            'total_paid' => $totals['total_paid'],
            'total_due' => $totals['total_due'],
        ];
    }

    /**
     * Totals ignore the payment preset so the summary stays in place while the
     * invoice list follows the selected payment status.
     *
     * @return array<string, string>
     */
    private function filterLabels(RawPurchaseReportFilterDTO $filters): array
    {
        $labels = [
            'Period' => $this->periodLabel($filters),
            'Store' => $this->nameOrAll(Store::queries()->nameForAuthenticatedTenant(...), $filters->storeId, 'All stores'),
            'Supplier' => $this->nameOrAll(Supplier::queries()->nameForAuthenticatedTenant(...), $filters->supplierId, 'All suppliers'),
            'Payment' => $filters->paymentStatus?->value ?? 'All payments',
        ];

        if ($filters->search !== null && $filters->search !== '') {
            $labels['Search'] = $filters->search;
        }

        return $labels;
    }

    private function periodLabel(RawPurchaseReportFilterDTO $filters): string
    {
        return match (true) {
            $filters->dateFrom !== null && $filters->dateTo !== null => $filters->dateFrom.' to '.$filters->dateTo,
            $filters->dateFrom !== null => 'From '.$filters->dateFrom,
            $filters->dateTo !== null => 'Up to '.$filters->dateTo,
            default => 'All time',
        };
    }

    /**
     * @param  callable(int): (string|null)  $resolveName
     */
    private function nameOrAll(callable $resolveName, ?int $id, string $allLabel): string
    {
        if ($id === null) {
            return $allLabel;
        }

        return $resolveName($id) ?? 'Not found';
    }
}
