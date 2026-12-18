<?php

namespace DA\HR\Actions\Report;

use App\Models\User;
use DA\Admin\Models\Tenant;
use DA\HR\DTO\Report\SalaryReportExportDTO;
use DA\HR\DTO\Report\SalaryReportFilterDTO;
use DA\HR\Models\SalaryPayment;
use DA\Inventory\Models\CurrencySetting;
use DA\Inventory\Services\TenantNumberFormatter;

class PrepareSalaryReportExport
{
    public function handle(SalaryReportFilterDTO $filters): SalaryReportExportDTO
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::queries()->findById((int) auth()->user()->tenant_id);

        return new SalaryReportExportDTO(
            businessName: (string) $tenant->name,
            generatedAt: now()->format('d M Y, h:i A'),
            numbers: TenantNumberFormatter::fromCurrencySetting(
                CurrencySetting::queries()->findForTenant(),
                (string) $tenant->currency,
            ),
            filterLabels: $this->filterLabels($filters),
            rows: SalaryPayment::queries()->reportRows($filters),
            totals: SalaryPayment::queries()->reportTotals($filters),
        );
    }

    /**
     * @return array<string, string>
     */
    private function filterLabels(SalaryReportFilterDTO $filters): array
    {
        $labels = [
            'Period' => $this->rangeLabel($filters->periodFrom, $filters->periodTo, 'All periods'),
            'Paid on' => $this->rangeLabel($filters->paidFrom, $filters->paidTo, 'Any paid date'),
            'Staff' => $this->staffName($filters->userId),
            'Cycle' => $filters->cycle?->label() ?? 'All cycles',
        ];

        if ($filters->year !== null) {
            $labels['Year'] = (string) $filters->year;
        }

        if ($filters->month !== null) {
            $labels['Month'] = (string) $filters->month;
        }

        if ($filters->week !== null) {
            $labels['Week'] = (string) $filters->week;
        }

        return $labels;
    }

    private function rangeLabel(?string $from, ?string $to, string $empty): string
    {
        return match (true) {
            $from !== null && $to !== null => $from.' to '.$to,
            $from !== null => 'From '.$from,
            $to !== null => 'Up to '.$to,
            default => $empty,
        };
    }

    private function staffName(?int $userId): string
    {
        if ($userId === null) {
            return 'All staff';
        }

        return User::query()->whereKey($userId)->value('name') ?? 'Not found';
    }
}
