<?php

namespace DA\HR\Actions\Salary;

use App\Models\User;
use DA\HR\DTO\Salary\SalaryPaymentDTO;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\Queries\StaffSalaryQueries;
use DA\HR\Models\SalaryPayment;
use DA\HR\Models\StaffSalary;
use DA\HR\Services\SalaryPeriod;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSalaryPayment
{
    public function __construct(private SalaryPeriod $periods) {}

    public function handle(SalaryPaymentDTO $dto): SalaryPayment
    {
        return DB::transaction(fn (): SalaryPayment => $this->create($dto));
    }

    public function create(SalaryPaymentDTO $dto): SalaryPayment
    {
        $user = (new StaffSalaryQueries)->findForTenant($dto->userId);
        $profile = $user->staffSalary;

        if (! $profile instanceof StaffSalary) {
            throw ValidationException::withMessages([
                'user_id' => 'This staff member has no salary profile.',
            ]);
        }

        if (! $profile->is_active) {
            throw ValidationException::withMessages([
                'user_id' => 'This salary profile is inactive.',
            ]);
        }

        $this->assertPeriodInput($profile->cycle, $dto);

        $period = $this->periodFor($profile->cycle, $dto);
        $amount = $this->amountFor($profile, $dto->amount);
        $deductedDays = $profile->cycle === SalaryCycle::Daily ? 0 : $dto->deductedDays;
        $payable = $this->periods->payable(
            $period['period_start'],
            $period['period_end'],
            $deductedDays,
            $amount,
            $this->monthDaysFor($profile, $dto),
        );

        User::query()->whereKey($user->id)->lockForUpdate()->first();

        if (SalaryPayment::queries()->overlaps($user->id, $period['period_start'], $period['period_end'])) {
            throw ValidationException::withMessages([
                'period' => 'This period is already paid.',
            ]);
        }

        $payment = new SalaryPayment;
        $payment->tenant_id = $user->tenant_id;
        $payment->user_id = $user->id;
        $payment->cycle = $profile->cycle;
        $payment->amount_mode = $profile->amount_mode;
        $payment->period_start = $period['period_start'];
        $payment->period_end = $period['period_end'];
        $payment->period_year = $profile->cycle === SalaryCycle::Daily ? null : $dto->year;
        $payment->period_month = $profile->cycle === SalaryCycle::Daily ? null : $dto->month;
        $payment->period_week = $profile->cycle === SalaryCycle::Weekly || $dto->payBy === 'week' ? $dto->week : null;
        $payment->period_payable_days = $payable['period_payable_days'];
        $payment->period_deducted_days = $payable['period_deducted_days'];
        $payment->amount = $amount;
        $payment->payable_amount = $payable['payable_amount'];
        $payment->paid_on = $dto->paidOn;
        $payment->note = $dto->note;
        $payment->created_by = auth()->id();
        $payment->updated_by = auth()->id();

        try {
            $payment->save();
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'period' => 'This period is already paid.',
            ]);
        }

        return $payment->fresh('user');
    }

    private function assertPeriodInput(SalaryCycle $cycle, SalaryPaymentDTO $dto): void
    {
        if ($cycle === SalaryCycle::Daily && $dto->date === null) {
            throw ValidationException::withMessages([
                'date' => 'The date field is required.',
            ]);
        }

        if ($cycle !== SalaryCycle::Daily && ($dto->year === null || $dto->month === null)) {
            throw ValidationException::withMessages([
                'month' => 'The year and month fields are required.',
            ]);
        }

        if (($cycle === SalaryCycle::Weekly || $dto->payBy === 'week') && $dto->week === null) {
            throw ValidationException::withMessages([
                'week' => 'The week field is required.',
            ]);
        }

        if ($dto->payBy === 'range' && ($dto->periodStart === null || $dto->periodEnd === null)) {
            throw ValidationException::withMessages([
                'period_start' => 'The period start field is required.',
            ]);
        }
    }

    /**
     * @return array{period_start: string, period_end: string, label: string, period_days: int}
     */
    private function periodFor(SalaryCycle $cycle, SalaryPaymentDTO $dto): array
    {
        if ($cycle === SalaryCycle::Monthly && $dto->payBy === 'week') {
            return $this->periods->preview(SalaryCycle::Weekly, null, $dto->year, $dto->month, $dto->week);
        }

        if ($cycle === SalaryCycle::Monthly && $dto->payBy === 'range') {
            return $this->periods->customRange((int) $dto->year, (int) $dto->month, (string) $dto->periodStart, (string) $dto->periodEnd);
        }

        return $this->periods->preview($cycle, $dto->date, $dto->year, $dto->month, $dto->week);
    }

    private function monthDaysFor(StaffSalary $profile, SalaryPaymentDTO $dto): ?int
    {
        if ($profile->cycle !== SalaryCycle::Monthly || $profile->amount_mode !== SalaryAmountMode::Fixed) {
            return null;
        }

        return $this->periods->monthDayCount((int) $dto->year, (int) $dto->month);
    }

    private function amountFor(StaffSalary $profile, ?string $amount): string
    {
        if ($profile->amount_mode === SalaryAmountMode::Fixed) {
            if ($profile->amount === null) {
                throw ValidationException::withMessages([
                    'amount' => 'This salary profile has no amount.',
                ]);
            }

            return (string) $profile->amount;
        }

        if ($amount === null) {
            throw ValidationException::withMessages([
                'amount' => 'The amount field is required.',
            ]);
        }

        return $amount;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000' || $driverCode === 1062 || $driverCode === 19;
    }
}
