<?php

namespace DA\Inventory\Models\Queries;

use Carbon\CarbonImmutable;
use DA\Inventory\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PaymentQueries extends BaseQueries
{
    /**
     * Paid amounts collected against completed sales in the range, grouped by method.
     *
     * @return Collection<int, object{payment_method: int|null, amount: string|float}>
     */
    public function paidAmountsForCompletedSales(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): Collection
    {
        return $this->eloquentBuilder()
            ->whereHas('sale', function (Builder $query) use ($dateFrom, $dateTo): void {
                $query->where('status', SaleStatus::Completed)
                    ->where('sale_date', '>=', $dateFrom->toDateString())
                    ->where('sale_date', '<', $dateTo->addDay()->toDateString());
            })
            ->select('payment_method')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as amount')
            ->groupBy('payment_method')
            ->orderByDesc('amount')
            ->toBase()
            ->get();
    }
}
