<?php

namespace DA\HR\Actions\Salary;

use DA\HR\DTO\Salary\UpdateSalaryPaymentDTO;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\SalaryPayment;
use DA\HR\Services\SalaryPeriod;

class UpdateSalaryPayment
{
    public function __construct(private SalaryPeriod $periods) {}

    public function handle(int $id, UpdateSalaryPaymentDTO $dto): SalaryPayment
    {
        $payment = SalaryPayment::queries()->findForTenant($id);
        $deductedDays = $payment->cycle === SalaryCycle::Daily
            ? 0
            : ($dto->deductedDays ?? (int) $payment->period_deducted_days);
        $payable = $this->periods->payable(
            $payment->period_start->toDateString(),
            $payment->period_end->toDateString(),
            $deductedDays,
            $dto->amount,
            $this->monthDaysFor($payment),
        );
        $payment->amount = $dto->amount;
        $payment->period_payable_days = $payable['period_payable_days'];
        $payment->period_deducted_days = $payable['period_deducted_days'];
        $payment->payable_amount = $payable['payable_amount'];
        $payment->paid_on = $dto->paidOn;
        $payment->note = $dto->note;
        $payment->updated_by = auth()->id();
        $payment->save();

        return $payment->refresh()->load('user');
    }

    private function monthDaysFor(SalaryPayment $payment): ?int
    {
        if ($payment->cycle !== SalaryCycle::Monthly || $payment->amount_mode !== SalaryAmountMode::Fixed) {
            return null;
        }

        $year = $payment->period_year ?? (int) $payment->period_start?->year;
        $month = $payment->period_month ?? (int) $payment->period_start?->month;

        return $this->periods->monthDayCount($year, $month);
    }
}
