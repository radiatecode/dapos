@php
    /** @var \DA\Inventory\DTO\Report\SupplierRawPurchaseReportExportDTO $report */
    $numbers = $report->numbers;
    $totals = $report->totals;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Supplier Raw Purchase Report</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; color: #212529; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 14px; margin: 0 0 10px; color: #495057; font-weight: normal; }
        .meta { width: 100%; margin-bottom: 12px; border-collapse: collapse; }
        .meta td { padding: 2px 8px 2px 0; vertical-align: top; }
        .meta .label { color: #6c757d; width: 90px; }
        table.summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.summary td { width: 33.33%; border: 1px solid #dee2e6; padding: 8px 10px; vertical-align: top; }
        table.summary .label { color: #6c757d; font-size: 10px; }
        table.summary .value { font-size: 16px; font-weight: bold; margin: 2px 0; }
        table.report { width: 100%; border-collapse: collapse; }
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
    <h2>Supplier Raw Purchase Report</h2>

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
                <div class="label">Total payment</div>
                <div class="value">{{ $numbers->amount($totals['total_payment']) }}</div>
            </td>
            <td>
                <div class="label">Total paid</div>
                <div class="value">{{ $numbers->amount($totals['total_paid']) }}</div>
            </td>
            <td>
                <div class="label">Total due</div>
                <div class="value">{{ $numbers->amount($totals['total_due']) }}</div>
            </td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th>Invoice no</th>
                <th>Date</th>
                <th class="text-end">Total payment ({{ $numbers->currencyCode }})</th>
                <th class="text-end">Paid ({{ $numbers->currencyCode }})</th>
                <th class="text-end">Due ({{ $numbers->currencyCode }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report->rows as $purchase)
                <tr>
                    <td>{{ $purchase->invoice_no }}</td>
                    <td>{{ $purchase->purchase_date?->format('d M Y') }}</td>
                    <td class="text-end">{{ $numbers->amount($purchase->grand_total) }}</td>
                    <td class="text-end">{{ $numbers->amount($purchase->paid_amount) }}</td>
                    <td class="text-end">{{ $numbers->amount($purchase->due_amount) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="empty">No raw purchases found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="text-end">{{ $numbers->amount($report->rows->sum('grand_total')) }}</td>
                <td class="text-end">{{ $numbers->amount($report->rows->sum('paid_amount')) }}</td>
                <td class="text-end">{{ $numbers->amount($report->rows->sum('due_amount')) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
