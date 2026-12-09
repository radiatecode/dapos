<?php

namespace DA\Inventory\Actions\Report;

use Carbon\CarbonImmutable;
use DA\Inventory\DTO\Report\ProfitReportFilterDTO;
use DA\Inventory\DTO\Report\TopSalesReportFilterDTO;
use DA\Inventory\Enums\PaymentMethod;
use DA\Inventory\Enums\ProfitReportSortColumn;
use DA\Inventory\Enums\TopSalesReportSortColumn;
use DA\Inventory\Models\Payment;
use DA\Inventory\Models\Sale;
use DA\Inventory\Models\SaleItem;
use DA\Inventory\Services\DashboardService;
use DA\Inventory\Services\Decimal;

class PrepareSalesSummary
{
    public function __construct(private DashboardService $dashboard) {}

    /**
     * One calendar month of completed sales: revenue against the previous
     * month, weekly totals, payment methods, categories, and the top products.
     *
     * @return array{
     *     month: string,
     *     label: string,
     *     revenue: string,
     *     average_order: string,
     *     tax_amount: string,
     *     net_profit: string,
     *     invoice_count: int,
     *     margin: string|null,
     *     change: array{change_amount: string, change_percentage: string|null, trend: string},
     *     weeks: list<array{label: string, amount: string}>,
     *     payments: list<array{method: string, amount: string, share: string}>,
     *     categories: list<array{name: string, amount: string, share: string}>,
     *     top_products: list<array{rank: int, name: string, variant_name: string|null, quantity: string, amount: string}>
     * }
     */
    public function handle(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->endOfMonth();
        $previousStart = $start->subMonth()->startOfMonth();

        $days = Sale::queries()->completedDailyFigures($start, $end);
        $invoiceCount = 0;
        $revenue = '0.0000';
        $tax = '0.0000';
        $weekCount = intdiv($start->daysInMonth - 1, 7) + 1;
        $weekAmounts = array_fill(1, $weekCount, '0.0000');

        foreach ($days as $day) {
            $invoiceCount += (int) $day->invoice_count;
            $revenue = Decimal::add($revenue, $day->sales_amount);
            $tax = Decimal::add($tax, $day->tax_amount);
            $index = intdiv(CarbonImmutable::parse((string) $day->sale_date)->day - 1, 7) + 1;

            if ($index >= 1 && $index <= $weekCount) {
                $weekAmounts[$index] = Decimal::add($weekAmounts[$index], $day->sales_amount);
            }
        }

        $profit = SaleItem::queries()->profitReportTotals($this->profitFilter($start, $end));
        $netProfit = $profit['gross_profit'];

        return [
            'month' => $start->format('Y-m'),
            'label' => $start->format('M Y'),
            'revenue' => $revenue,
            'average_order' => $invoiceCount === 0
                ? '0.0000'
                : Decimal::div($revenue, (string) $invoiceCount),
            'tax_amount' => $tax,
            'net_profit' => $netProfit,
            'invoice_count' => $invoiceCount,
            'margin' => Decimal::isZero($revenue) ? null : $this->share($netProfit, $revenue),
            'change' => $this->dashboard->compareWithPrevious(
                $revenue,
                Sale::queries()->completedRevenueBetween($previousStart, $previousStart->endOfMonth()),
            ),
            'weeks' => $this->weeks($weekAmounts),
            'payments' => $this->payments($start, $end),
            'categories' => $this->categories($start, $end),
            'top_products' => $this->topProducts($start, $end),
        ];
    }

    /**
     * @param  array<int, string>  $amounts
     * @return list<array{label: string, amount: string}>
     */
    private function weeks(array $amounts): array
    {
        $weeks = [];

        foreach ($amounts as $index => $amount) {
            $weeks[] = [
                'label' => 'Wk '.$index,
                'amount' => $amount,
            ];
        }

        return $weeks;
    }

    /**
     * @return list<array{method: string, amount: string, share: string}>
     */
    private function payments(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = [];
        $total = '0.0000';

        foreach (Payment::queries()->paidAmountsForCompletedSales($start, $end) as $row) {
            $amount = Decimal::normalize($row->amount);

            if (! Decimal::isPositive($amount)) {
                continue;
            }

            $rows[] = [
                'method' => $this->paymentLabel($row->payment_method),
                'amount' => $amount,
            ];
            $total = Decimal::add($total, $amount);
        }

        return array_map(fn (array $row): array => [
            'method' => $row['method'],
            'amount' => $row['amount'],
            'share' => $this->share($row['amount'], $total),
        ], $rows);
    }

    /**
     * @return list<array{name: string, amount: string, share: string}>
     */
    private function categories(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $amounts = [];

        foreach (SaleItem::queries()->categoryAmounts($start->toDateString(), $end->toDateString()) as $row) {
            $name = trim((string) ($row->category_name ?? ''));
            $name = $name === '' ? 'Uncategorised' : $name;
            $amounts[$name] = Decimal::add($amounts[$name] ?? '0', $row->amount);
        }

        uksort($amounts, function (string $left, string $right) use ($amounts): int {
            return Decimal::compare($amounts[$right], $amounts[$left]);
        });

        $total = '0.0000';

        foreach ($amounts as $amount) {
            $total = Decimal::add($total, $amount);
        }

        $categories = [];

        foreach ($amounts as $name => $amount) {
            if (! Decimal::isPositive($amount)) {
                continue;
            }

            $categories[] = [
                'name' => $name,
                'amount' => $amount,
                'share' => $this->share($amount, $total),
            ];
        }

        return $categories;
    }

    /**
     * @return list<array{rank: int, name: string, variant_name: string|null, quantity: string, amount: string}>
     */
    private function topProducts(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $filters = new TopSalesReportFilterDTO(
            dateFrom: $start->toDateString(),
            dateTo: $end->toDateString(),
            storeId: null,
            brandId: null,
            categoryId: null,
            search: null,
            sortBy: TopSalesReportSortColumn::SoldAmount,
            sortDirection: 'desc',
        );

        $products = [];

        foreach (SaleItem::queries()->paginateTopSalesReport($filters, 10) as $row) {
            $variant = trim((string) ($row->variant_name ?? ''));

            $products[] = [
                'rank' => (int) $row->rank,
                'name' => (string) $row->product_name,
                'variant_name' => $variant === '' ? null : $variant,
                'quantity' => Decimal::normalize($row->sold_quantity),
                'amount' => Decimal::normalize($row->sold_amount),
            ];
        }

        return $products;
    }

    private function profitFilter(CarbonImmutable $start, CarbonImmutable $end): ProfitReportFilterDTO
    {
        return new ProfitReportFilterDTO(
            dateFrom: $start->toDateString(),
            dateTo: $end->toDateString(),
            storeId: null,
            categoryId: null,
            brandId: null,
            search: null,
            sortBy: ProfitReportSortColumn::GrossProfit,
            sortDirection: 'desc',
        );
    }

    private function paymentLabel(mixed $method): string
    {
        $paymentMethod = is_numeric($method) ? PaymentMethod::tryFrom((int) $method) : null;

        return match ($paymentMethod) {
            PaymentMethod::CASH => 'Cash',
            PaymentMethod::CARD => 'Card',
            PaymentMethod::BANK_TRANSFER => 'Bank transfer',
            PaymentMethod::MOBILE_BANKING => 'Mobile banking',
            PaymentMethod::DUE => 'Due',
            default => 'Other',
        };
    }

    private function share(string $amount, string $total): string
    {
        return Decimal::div(Decimal::mul($amount, '100'), $total);
    }
}
