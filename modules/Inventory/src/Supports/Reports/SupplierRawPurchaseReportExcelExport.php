<?php

namespace DA\Inventory\Supports\Reports;

use DA\Inventory\DTO\Report\SupplierRawPurchaseReportExportDTO;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SupplierRawPurchaseReportExcelExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStyles, WithTitle
{
    public function __construct(private SupplierRawPurchaseReportExportDTO $report) {}

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $totals = $this->report->totals;
        $sheet = [
            [$this->report->businessName],
            ['Supplier Raw Purchase Report'],
        ];

        foreach ($this->report->filterLabels as $label => $value) {
            $sheet[] = [$label, $value];
        }

        $sheet[] = ['Generated at', $this->report->generatedAt];
        $sheet[] = [null];
        $sheet[] = ['Summary'];
        $sheet[] = ['Total payment', (float) $totals['total_payment']];
        $sheet[] = ['Total paid', (float) $totals['total_paid']];
        $sheet[] = ['Total due', (float) $totals['total_due']];
        $sheet[] = [null];
        $sheet[] = $this->headings();

        $payment = 0.0;
        $paid = 0.0;
        $due = 0.0;

        foreach ($this->report->rows->values() as $purchase) {
            $linePayment = (float) $purchase->grand_total;
            $linePaid = (float) $purchase->paid_amount;
            $lineDue = (float) $purchase->due_amount;
            $payment += $linePayment;
            $paid += $linePaid;
            $due += $lineDue;

            $sheet[] = [
                $purchase->invoice_no,
                $purchase->purchase_date?->format('d M Y'),
                $linePayment,
                $linePaid,
                $lineDue,
            ];
        }

        $sheet[] = [
            'Total',
            null,
            $payment,
            $paid,
            $due,
        ];

        return $sheet;
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'D' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'E' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $summaryRow = 2 + count($this->report->filterLabels) + 1 + 1 + 1;
        $headingRow = $this->headingRowNumber();
        $totalRow = $headingRow + $this->report->rows->count() + 1;

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['bold' => true, 'size' => 12]],
            $summaryRow => ['font' => ['bold' => true, 'size' => 12]],
            $headingRow => [
                'font' => ['bold' => true],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E9ECEF']],
            ],
            $totalRow => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return 'Supplier Raw Purchase Report';
    }

    /**
     * @return list<string>
     */
    private function headings(): array
    {
        $currencyCode = $this->report->numbers->currencyCode;

        return [
            'Invoice no',
            'Date',
            'Total payment ('.$currencyCode.')',
            'Paid ('.$currencyCode.')',
            'Due ('.$currencyCode.')',
        ];
    }

    private function headingRowNumber(): int
    {
        return 2 + count($this->report->filterLabels) + 1 + 1 + 1 + 3 + 1 + 1;
    }
}
