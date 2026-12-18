<?php

namespace DA\HR\Models\Queries;

use App\Models\User;
use DA\HR\DTO\Report\SalaryReportFilterDTO;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\SalaryPayment;
use DA\Inventory\Services\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SalaryPaymentQueries extends BaseQueries
{
    /**
     * @return LengthAwarePaginator<int, SalaryPayment>
     */
    public function paginate(
        int $perPage = 15,
        ?int $userId = null,
        ?SalaryCycle $cycle = null,
        ?string $periodFrom = null,
        ?string $periodTo = null,
    ): LengthAwarePaginator {
        return $this->forAuthenticatedTenant()
            ->with('user')
            ->when($userId, fn (Builder $query) => $query->where('user_id', $userId))
            ->when($cycle instanceof SalaryCycle, fn (Builder $query) => $query->where('cycle', $cycle))
            ->when(filled($periodFrom), fn (Builder $query) => $query->whereDate('period_end', '>=', $periodFrom))
            ->when(filled($periodTo), fn (Builder $query) => $query->whereDate('period_start', '<=', $periodTo))
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForTenant(int $id): SalaryPayment
    {
        /** @var SalaryPayment $payment */
        $payment = $this->forAuthenticatedTenant()->with('user')->findOrFail($id);

        return $payment;
    }

    /**
     * @return LengthAwarePaginator<int, SalaryPayment>
     */
    public function paginateReport(SalaryReportFilterDTO $filters, int $perPage): LengthAwarePaginator
    {
        return $this->reportRowsQuery($filters)->paginate($perPage);
    }

    /**
     * @return array{
     *     payment_count: int,
     *     total_amount: string,
     *     staff: list<array{user_id: int, name: string, department: string|null, designation: string|null, payment_count: int, total_amount: string}>
     * }
     */
    public function reportTotals(SalaryReportFilterDTO $filters): array
    {
        $row = $this->reportFiltered($filters)
            ->toBase()
            ->selectRaw('COUNT(*) as payment_count, COALESCE(SUM(payable_amount), 0) as total_amount')
            ->first();

        $staffLines = $this->reportFiltered($filters)
            ->toBase()
            ->selectRaw('user_id, COUNT(*) as payment_count, COALESCE(SUM(payable_amount), 0) as total_amount')
            ->groupBy('user_id')
            ->orderBy('user_id')
            ->get();

        $users = User::query()
            ->with(['orgEmployee.department', 'orgEmployee.designation'])
            ->whereIn('id', $staffLines->pluck('user_id'))
            ->get()
            ->keyBy('id');

        return [
            'payment_count' => (int) ($row->payment_count ?? 0),
            'total_amount' => Decimal::normalize($row->total_amount ?? 0),
            'staff' => $staffLines->map(function (object $line) use ($users): array {
                /** @var User|null $user */
                $user = $users->get($line->user_id);

                return [
                    'user_id' => (int) $line->user_id,
                    'name' => $user?->name ?? '',
                    'department' => $user?->orgEmployee?->department?->name,
                    'designation' => $user?->orgEmployee?->designation?->name,
                    'payment_count' => (int) $line->payment_count,
                    'total_amount' => Decimal::normalize($line->total_amount),
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return Collection<int, SalaryPayment>
     */
    public function reportRows(SalaryReportFilterDTO $filters): Collection
    {
        return $this->reportRowsQuery($filters)->get();
    }

    /**
     * @return Builder<SalaryPayment>
     */
    private function reportRowsQuery(SalaryReportFilterDTO $filters): Builder
    {
        return $this->reportFiltered($filters)
            ->with(['user.orgEmployee.department', 'user.orgEmployee.designation'])
            ->orderByDesc('period_start')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<SalaryPayment>
     */
    private function reportFiltered(SalaryReportFilterDTO $filters): Builder
    {
        return $this->forAuthenticatedTenant()
            ->when($filters->userId !== null, fn (Builder $query) => $query->where('user_id', $filters->userId))
            ->when($filters->cycle instanceof SalaryCycle, fn (Builder $query) => $query->where('cycle', $filters->cycle))
            ->when($filters->year !== null, fn (Builder $query) => $query->where('period_year', $filters->year))
            ->when($filters->month !== null, fn (Builder $query) => $query->where('period_month', $filters->month))
            ->when($filters->week !== null, fn (Builder $query) => $query->where('period_week', $filters->week))
            ->when(filled($filters->periodFrom), fn (Builder $query) => $query->whereDate('period_end', '>=', $filters->periodFrom))
            ->when(filled($filters->periodTo), fn (Builder $query) => $query->whereDate('period_start', '<=', $filters->periodTo))
            ->when(filled($filters->paidFrom), fn (Builder $query) => $query->whereDate('paid_on', '>=', $filters->paidFrom))
            ->when(filled($filters->paidTo), fn (Builder $query) => $query->whereDate('paid_on', '<=', $filters->paidTo));
    }

    public function overlaps(int $userId, string $periodStart, string $periodEnd): bool
    {
        return $this->forAuthenticatedTenant()
            ->where('user_id', $userId)
            ->whereDate('period_start', '<=', $periodEnd)
            ->whereDate('period_end', '>=', $periodStart)
            ->exists();
    }

    private function forAuthenticatedTenant(): Builder
    {
        return $this->eloquentBuilder()
            ->where('tenant_id', auth()->user()->tenant_id);
    }
}
