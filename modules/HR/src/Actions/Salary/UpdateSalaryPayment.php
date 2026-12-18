<?php

namespace DA\HR\Actions\Salary;

use DA\HR\DTO\Salary\UpdateSalaryPaymentDTO;
use DA\HR\Models\SalaryPayment;
use DA\HR\Services\SalaryPeriod;

class UpdateSalaryPayment
{
    public function __construct(private SalaryPeriod $periods) {}

    public function handle(int $id, UpdateSalaryPaymentDTO $dto): SalaryPayment
    {
        $payment = SalaryPayment::queries()->findForTenant($id);
        $deductedDays = $dto->deductedDays ?? (int) $payment->period_deducted_days;
        $payable = $this->periods->payable(
            $payment->period_start->toDateString(),
            $payment->period_end->toDateString(),
            $deductedDays,
            $dto->amount,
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
}
