<?php

namespace DA\Inventory\Models\Queries;

use DA\Inventory\DTO\Report\RawPurchaseReportFilterDTO;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Services\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RawPurchaseQueries extends BaseQueries
{
    /**
     * @return LengthAwarePaginator<int, RawPurchase>
     */
    public function paginateNewestFirst(
        int $perPage = 15,
        ?RawPurchaseStatus $status = null,
        ?RawPurchasePaymentStatus $paymentStatus = null,
        ?int $supplierId = null,
        ?string $search = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): LengthAwarePaginator {
        return $this->filtered($status, $paymentStatus, $supplierId, $search, $dateFrom, $dateTo)
            ->with(['supplier', 'store', 'payments.recorder'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * @return array{
     *     total_purchases: int,
     *     total_amount: string,
     *     received_count: int,
     *     pending_count: int,
     *     ordered_count: int,
     *     paid_count: int,
     *     unpaid_count: int,
     *     partial_count: int
     * }
     */
    public function summary(): array
    {
        $row = $this->forAuthenticatedTenant()
            ->selectRaw(
                'COUNT(*) as total_purchases,
                COALESCE(SUM(grand_total), 0) as total_amount,
                COALESCE(SUM(status = ?), 0) as received_count,
                COALESCE(SUM(status = ?), 0) as pending_count,
                COALESCE(SUM(status = ?), 0) as ordered_count,
                COALESCE(SUM(payment_status = ?), 0) as paid_count,
                COALESCE(SUM(payment_status = ?), 0) as unpaid_count,
                COALESCE(SUM(payment_status = ?), 0) as partial_count',
                [
                    RawPurchaseStatus::Received->value,
                    RawPurchaseStatus::Pending->value,
                    RawPurchaseStatus::Ordered->value,
                    RawPurchasePaymentStatus::Paid->value,
                    RawPurchasePaymentStatus::Unpaid->value,
                    RawPurchasePaymentStatus::Partial->value,
                ],
            )
            ->first();

        return [
            'total_purchases' => (int) ($row?->total_purchases ?? 0),
            'total_amount' => Decimal::normalize($row?->total_amount ?? 0),
            'received_count' => (int) ($row?->received_count ?? 0),
            'pending_count' => (int) ($row?->pending_count ?? 0),
            'ordered_count' => (int) ($row?->ordered_count ?? 0),
            'paid_count' => (int) ($row?->paid_count ?? 0),
            'unpaid_count' => (int) ($row?->unpaid_count ?? 0),
            'partial_count' => (int) ($row?->partial_count ?? 0),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, RawPurchase>
     */
    public function paginateReport(RawPurchaseReportFilterDTO $filters, int $perPage): LengthAwarePaginator
    {
        return $this->reportRowsQuery($filters)->paginate($perPage);
    }

    /**
     * Payment status is omitted so the report totals stay in place when a payment pill filters the list.
     *
     * @return array{
     *     total_purchases: int,
     *     total_amount: string,
     *     total_paid: string,
     *     total_due: string,
     *     paid_count: int,
     *     unpaid_count: int,
     *     partial_count: int
     * }
     */
    public function reportTotals(RawPurchaseReportFilterDTO $filters): array
    {
        $paid = $this->paidSubquery();
        $row = $this->reportFiltered($filters, false)
            ->toBase()
            ->selectRaw(
                "COUNT(*) as total_purchases,
                COALESCE(SUM(grand_total), 0) as total_amount,
                COALESCE(SUM({$paid}), 0) as total_paid,
                COALESCE(SUM(grand_total - {$paid}), 0) as total_due,
                COALESCE(SUM(payment_status = ?), 0) as paid_count,
                COALESCE(SUM(payment_status = ?), 0) as unpaid_count,
                COALESCE(SUM(payment_status = ?), 0) as partial_count",
                [
                    RawPurchasePaymentStatus::Paid->value,
                    RawPurchasePaymentStatus::Unpaid->value,
                    RawPurchasePaymentStatus::Partial->value,
                ],
            )
            ->first();

        return [
            'total_purchases' => (int) ($row?->total_purchases ?? 0),
            'total_amount' => Decimal::normalize($row?->total_amount ?? 0),
            'total_paid' => Decimal::normalize($row?->total_paid ?? 0),
            'total_due' => Decimal::normalize($row?->total_due ?? 0),
            'paid_count' => (int) ($row?->paid_count ?? 0),
            'unpaid_count' => (int) ($row?->unpaid_count ?? 0),
            'partial_count' => (int) ($row?->partial_count ?? 0),
        ];
    }

    /**
     * @return Collection<int, RawPurchase>
     */
    public function reportRows(RawPurchaseReportFilterDTO $filters): Collection
    {
        return $this->reportRowsQuery($filters)->get();
    }

    /**
     * @return LengthAwarePaginator<int, RawPurchase>
     */
    public function paginateSupplierReport(RawPurchaseReportFilterDTO $filters, int $perPage): LengthAwarePaginator
    {
        return $this->supplierReportRowsQuery($filters)->paginate($perPage);
    }

    /**
     * @return Collection<int, RawPurchase>
     */
    public function supplierReportRows(RawPurchaseReportFilterDTO $filters): Collection
    {
        return $this->supplierReportRowsQuery($filters)->get();
    }

    public function findForTenant(int $id): RawPurchase
    {
        /** @var RawPurchase $purchase */
        $purchase = $this->forAuthenticatedTenant()->findOrFail($id);

        return $purchase;
    }

    public function findForDetail(int $id): RawPurchase
    {
        /** @var RawPurchase $purchase */
        $purchase = $this->forAuthenticatedTenant()
            ->with([
                'supplier',
                'store',
                'creator',
                'items.item.category',
                'items.item.brand',
                'items.item.unit',
                'payments.recorder',
            ])
            ->findOrFail($id);

        return $purchase;
    }

    public function invoiceNumberExists(string $invoiceNo, ?int $ignoreId = null): bool
    {
        return $this->forAuthenticatedTenant()
            ->where('invoice_no', $invoiceNo)
            ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function nextInvoiceNumber(): string
    {
        $base = 'RM-'.now()->format('Ymd');
        $suffix = $this->forAuthenticatedTenant()
            ->where('invoice_no', 'like', $base.'-%')
            ->count() + 1;

        do {
            $number = $base.'-'.str_pad((string) $suffix, 4, '0', STR_PAD_LEFT);
            $suffix++;
        } while ($this->invoiceNumberExists($number));

        return $number;
    }

    /**
     * @return Builder<RawPurchase>
     */
    private function filtered(
        ?RawPurchaseStatus $status,
        ?RawPurchasePaymentStatus $paymentStatus,
        ?int $supplierId,
        ?string $search,
        ?string $dateFrom,
        ?string $dateTo,
    ): Builder {
        $term = trim((string) $search);

        return $this->forAuthenticatedTenant()
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($paymentStatus !== null, fn (Builder $query) => $query->where('payment_status', $paymentStatus))
            ->when($supplierId !== null, fn (Builder $query) => $query->where('supplier_id', $supplierId))
            ->when($dateFrom !== null, fn (Builder $query) => $query->where('purchase_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $query) => $query->where('purchase_date', '<=', $dateTo))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function (Builder $inner) use ($like): void {
                    $inner->where('invoice_no', 'like', $like)
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $like));
                });
            });
    }

    /**
     * @return Builder<RawPurchase>
     */
    private function reportRowsQuery(RawPurchaseReportFilterDTO $filters): Builder
    {
        return $this->reportFiltered($filters, true)
            ->with(['supplier', 'store'])
            ->withSum('payments as paid_amount', 'amount')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<RawPurchase>
     */
    private function supplierReportRowsQuery(RawPurchaseReportFilterDTO $filters): Builder
    {
        return $this->reportFiltered($filters, true)
            ->withSum('payments as paid_amount', 'amount')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<RawPurchase>
     */
    private function reportFiltered(RawPurchaseReportFilterDTO $filters, bool $includePayment): Builder
    {
        $term = trim((string) $filters->search);

        return $this->forAuthenticatedTenant()
            ->when($includePayment && $filters->paymentStatus !== null, fn (Builder $query) => $query->where('payment_status', $filters->paymentStatus))
            ->when($filters->supplierId !== null, fn (Builder $query) => $query->where('supplier_id', $filters->supplierId))
            ->when($filters->storeId !== null, fn (Builder $query) => $query->where('store_id', $filters->storeId))
            ->when(filled($filters->dateFrom), fn (Builder $query) => $query->whereDate('purchase_date', '>=', $filters->dateFrom))
            ->when(filled($filters->dateTo), fn (Builder $query) => $query->whereDate('purchase_date', '<=', $filters->dateTo))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function (Builder $inner) use ($like): void {
                    $inner->where('invoice_no', 'like', $like)
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $like));
                });
            });
    }

    private function paidSubquery(): string
    {
        return '(select coalesce(sum(raw_purchase_payments.amount), 0) from raw_purchase_payments where raw_purchase_payments.raw_purchases_id = raw_purchases.id and raw_purchase_payments.tenant_id = raw_purchases.tenant_id)';
    }

    /**
     * @return Builder<RawPurchase>
     */
    private function forAuthenticatedTenant(): Builder
    {
        return $this->eloquentBuilder()->where('tenant_id', auth()->user()->tenant_id);
    }
}
