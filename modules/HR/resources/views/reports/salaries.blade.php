@php
    /** @var \DA\HR\DTO\Report\SalaryReportExportDTO $report */
    $numbers = $report->numbers;
    $totals = $report->totals;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Salary Report</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; color: #212529; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 14px; margin: 0 0 10px; color: #495057; font-weight: normal; }
        .meta { width: 100%; margin-bottom: 12px; border-collapse: collapse; }
        .meta td { padding: 2px 8px 2px 0; vertical-align: top; }
        .meta .label { color: #6c757d; width: 90px; }
        table.summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.summary td { width: 33%; border: 1px solid #dee2e6; padding: 8px 10px; vertical-align: top; }
        table.summary .label { color: #6c757d; font-size: 10px; }
        table.summary .value { font-size: 16px; font-weight: bold; margin: 2px 0; }
        table.report { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.report thead { display: table-header-group; }
        table.report tr { page-break-inside: avoid; }
        table.report th, table.report td { border: 1px solid #dee2e6; padding: 5px 6px; }
        table.report th { background: #e9ecef; text-align: left; }
        table.report tfoot td { font-weight: bold; background: #f8f9fa; }
        .text-end { text-align: right; }
        .empty { text-align: center; padding: 16px; color: #6c757d; }
    </style>
</head>
<body>
    <h1>{{ $report->businessName }}</h1>
    <h2>Salary Report</h2>

    <table class="meta">
        @foreach ($report->filterLabels as $label => $value)
            <tr>
                <td class="label">{{ $label }}</td>
                <td>{{ $value }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="label">Generated at</td>
            <td>{{ $report->generatedAt }}</td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td>
                <div class="label">Payments</div>
                <div class="value">{{ $totals['payment_count'] }}</div>
            </td>
            <td>
                <div class="label">Payable amount</div>
                <div class="value">{{ $numbers->amount($totals['total_amount']) }}</div>
            </td>
            <td>
                <div class="label">Staff</div>
                <div class="value">{{ count($totals['staff']) }}</div>
            </td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th>Staff</th>
                <th>Department</th>
                <th>Designation</th>
                <th class="text-end">Payments</th>
                <th class="text-end">Payable amount ({{ $numbers->currencyCode }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($totals['staff'] as $staff)
                <tr>
                    <td>{{ $staff['name'] }}</td>
                    <td>{{ $staff['department'] ?? '-' }}</td>
                    <td>{{ $staff['designation'] ?? '-' }}</td>
                    <td class="text-end">{{ $staff['payment_count'] }}</td>
                    <td class="text-end">{{ $numbers->amount($staff['total_amount']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="empty">No salary payments found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th style="width: 28px;">#</th>
                <th>Staff</th>
                <th>Cycle</th>
                <th>Period</th>
                <th class="text-end">Days</th>
                <th class="text-end">Amount</th>
                <th class="text-end">Payable</th>
                <th>Paid on</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report->rows as $payment)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $payment->user?->name }}</td>
                    <td>{{ $payment->cycle->label() }}</td>
                    <td>{{ $payment->periodLabel() }}</td>
                    <td class="text-end">{{ $payment->period_payable_days }}</td>
                    <td class="text-end">{{ $numbers->amount($payment->amount) }}</td>
                    <td class="text-end">{{ $numbers->amount($payment->payable_amount) }}</td>
                    <td>{{ $payment->paid_on?->format('d M Y') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="empty">No salary payments found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">Listed payments ({{ $report->rows->count() }})</td>
                <td class="text-end">{{ $numbers->amount($report->rows->sum('payable_amount')) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
