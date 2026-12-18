<?php

namespace DA\HR\Services;

use Carbon\Carbon;
use DA\HR\Enums\SalaryCycle;
use Illuminate\Validation\ValidationException;

class SalaryPeriod
{
    /**
     * @return array{period_start: string, period_end: string, label: string, period_days: int}
     */
    public function preview(SalaryCycle $cycle, ?string $date, ?int $year, ?int $month, ?int $week): array
    {
        if ($cycle === SalaryCycle::Daily) {
            $day = Carbon::parse($date)->startOfDay();

            return $this->range($day, $day);
        }

        $monthStart = Carbon::parse(sprintf('%04d-%02d-01', $year, $month))->startOfDay();

        if ($cycle === SalaryCycle::Monthly) {
            return $this->range($monthStart, $monthStart->copy()->endOfMonth()->startOfDay());
        }

        $start = $monthStart->copy()->addDays(($week - 1) * 7);

        if ($start->month !== $monthStart->month || $start->year !== $monthStart->year) {
            throw ValidationException::withMessages([
                'week' => 'The selected week is not in this month.',
            ]);
        }

        $end = $start->copy()->addDays(6);
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        if ($end->greaterThan($monthEnd)) {
            $end = $monthEnd;
        }

        return $this->range($start, $end);
    }

    public function dayCount(string $start, string $end): int
    {
        return (int) Carbon::parse($start)->startOfDay()->diffInDays(Carbon::parse($end)->startOfDay(), true) + 1;
    }

    /**
     * @return array{period_days: int, period_payable_days: int, period_deducted_days: int, payable_amount: string}
     */
    public function payable(string $start, string $end, int $deductedDays, string $amount): array
    {
        $periodDays = $this->dayCount($start, $end);

        if ($deductedDays > $periodDays) {
            throw ValidationException::withMessages([
                'deducted_days' => 'The deducted days cannot be more than '.$periodDays.' days in this period.',
            ]);
        }

        $payableDays = $periodDays - $deductedDays;

        return [
            'period_days' => $periodDays,
            'period_payable_days' => $payableDays,
            'period_deducted_days' => $deductedDays,
            'payable_amount' => bcmul($amount, (string) $payableDays, 4),
        ];
    }

    /**
     * @return array{period_start: string, period_end: string, label: string, period_days: int}
     */
    private function range(Carbon $start, Carbon $end): array
    {
        $label = $start->format('j M Y');

        if (! $start->isSameDay($end)) {
            $label .= ' – '.$end->format('j M Y');
        }

        return [
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'label' => $label,
            'period_days' => $this->dayCount($start->toDateString(), $end->toDateString()),
        ];
    }
}
