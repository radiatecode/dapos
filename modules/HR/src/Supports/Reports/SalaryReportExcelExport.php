<?php

namespace DA\HR\Supports\Reports;

use DA\HR\DTO\Report\SalaryReportExportDTO;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalaryReportExcelExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStyles, WithTitle
{
    public function __construct(private SalaryReportExportDTO $report) {}

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $totals = $this->report->totals;
        $sheet = [
            [$this->report->businessName],
            ['Salary Report'],
        ];

        foreach ($this->report->filterLabels as $label => $value) {
            $sheet[] = [$label, $value];
        }

        $sheet[] = ['Generated at', $this->report->generatedAt];
        $sheet[] = [null];
        $sheet[] = ['Summary'];
        $sheet[] = ['Payments', $totals['payment_count']];
        $sheet[] = ['Payable amount', (float) $totals['total_amount']];
        $sheet[] = [null];
        $sheet[] = ['Staff', 'Department', 'Designation', 'Payments', 'Payable amount'];

        foreach ($totals['staff'] as $staff) {
            $sheet[] = [
                $staff['name'],
                $staff['department'],
                $staff['designation'],
                $staff['payment_count'],
                (float) $staff['total_amount'],
            ];
        }

        $sheet[] = [null];
        $sheet[] = $this->headings();

        $payable = 0.0;

        foreach ($this->report->rows->values() as $index => $payment) {
            $lineAmount = (float) $payment->payable_amount;
            $payable += $lineAmount;

            $sheet[] = [
                $index + 1,
                $payment->user?->name,
                $payment->user?->orgEmployee?->department?->name,
                $payment->user?->orgEmployee?->designation?->name,
                $payment->cycle->label(),
                $payment->periodLabel(),
                $payment->period_payable_days,
                $payment->period_deducted_days,
                (float) $payment->amount,
                $lineAmount,
                $payment->paid_on?->format('d M Y'),
            ];
        }

        $sheet[] = [
            'Total', null, null, null, null, null, null, null, null,
            $payable,
        ];

        return $sheet;
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'E' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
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
        return 'Salary Report';
    }

    /**
     * @return list<string>
     */
    private function headings(): array
    {
        $currencyCode = $this->report->numbers->currencyCode;

        return [
            '#',
            'Staff',
            'Department',
            'Designation',
            'Cycle',
            'Period',
            'Payable days',
            'Deducted days',
            'Amount ('.$currencyCode.')',
            'Payable amount ('.$currencyCode.')',
            'Paid on',
        ];
    }

    private function headingRowNumber(): int
    {
        return 2
            + count($this->report->filterLabels)
            + 1
            + 1
            + 1
            + 2
            + 1
            + 1
            + count($this->report->totals['staff'])
            + 1
            + 1;
    }
}
