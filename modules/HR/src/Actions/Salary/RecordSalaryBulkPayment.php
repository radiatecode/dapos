<?php

namespace DA\HR\Actions\Salary;

use DA\HR\DTO\Salary\SalaryBulkPaymentDTO;
use DA\HR\DTO\Salary\SalaryPaymentDTO;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\Queries\StaffSalaryQueries;
use DA\HR\Models\SalaryPayment;
use DA\HR\Models\StaffSalary;
use DA\HR\Services\SalaryPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordSalaryBulkPayment
{
    public function __construct(
        private SalaryPeriod $periods,
        private CreateSalaryPayment $createPayment,
    ) {}

    /**
     * @return array{period: array{period_start: string, period_end: string, label: string, period_days: int}, employees: list<array{user_id: int, name: string, email: string, cycle: string, cycle_label: string, amount_mode: string, amount_mode_label: string, amount: string|null, already_paid: bool}>}
     */
    public function preview(SalaryBulkPaymentDTO $dto): array
    {
        $period = $this->periodFor($dto);
        $profiles = StaffSalary::query()
            ->with('user')
            ->where('cycle', $dto->cycle)
            ->where('is_active', true)
            ->orderBy('user_id')
            ->get();

        $paidUserIds = SalaryPayment::query()
            ->whereIn('user_id', $profiles->pluck('user_id'))
            ->whereDate('period_start', '<=', $period['period_end'])
            ->whereDate('period_end', '>=', $period['period_start'])
            ->pluck('user_id');

        $employees = $profiles->map(function (StaffSalary $profile) use ($paidUserIds): array {
            return [
                'user_id' => $profile->user_id,
                'name' => $profile->user->name,
                'email' => $profile->user->email,
                'cycle' => $profile->cycle->value,
                'cycle_label' => $profile->cycle->label(),
                'amount_mode' => $profile->amount_mode->value,
                'amount_mode_label' => $profile->amount_mode->label(),
                'amount' => $profile->amount,
                'already_paid' => $paidUserIds->contains($profile->user_id),
            ];
        })->values()->all();

        return [
            'period' => $period,
            'employees' => $employees,
        ];
    }

    /**
     * @return array{created: Collection<int, SalaryPayment>, period: array{period_start: string, period_end: string, label: string}}
     */
    public function handle(SalaryBulkPaymentDTO $dto): array
    {
        return DB::transaction(function () use ($dto): array {
            $period = $this->periodFor($dto);
            $created = collect();

            foreach ($dto->employees as $employee) {
                $profile = $this->profileFor((int) $employee['user_id'], $dto->cycle);
                $amount = null;

                if ($profile->amount_mode === SalaryAmountMode::Variable) {
                    if ($employee['amount'] === null) {
                        throw ValidationException::withMessages([
                            'employees' => 'Enter an amount for '.$profile->user->name.'.',
                        ]);
                    }

                    $amount = $employee['amount'];
                }

                $deductedDays = (int) ($employee['deducted_days'] ?? 0);

                if ($deductedDays > $period['period_days']) {
                    throw ValidationException::withMessages([
                        'employees' => $profile->user->name.' has more deducted days than this period.',
                    ]);
                }

                $created->push($this->createPayment->create(new SalaryPaymentDTO(
                    userId: $profile->user_id,
                    date: $dto->date,
                    year: $dto->year,
                    month: $dto->month,
                    week: $dto->week,
                    paidOn: (string) $dto->paidOn,
                    amount: $amount,
                    note: null,
                    deductedDays: $deductedDays,
                )));
            }

            return [
                'created' => $created,
                'period' => $period,
            ];
        });
    }

    /**
     * @return array{period_start: string, period_end: string, label: string, period_days: int}
     */
    private function periodFor(SalaryBulkPaymentDTO $dto): array
    {
        return $this->periods->preview($dto->cycle, $dto->date, $dto->year, $dto->month, $dto->week);
    }

    private function profileFor(int $userId, SalaryCycle $cycle): StaffSalary
    {
        $user = (new StaffSalaryQueries)->findForTenant($userId);
        $profile = $user->staffSalary;

        if (! $profile instanceof StaffSalary || ! $profile->is_active) {
            throw ValidationException::withMessages([
                'employees' => $user->name.' has no active salary profile.',
            ]);
        }

        if ($profile->cycle !== $cycle) {
            throw ValidationException::withMessages([
                'employees' => $user->name.' is not on this salary cycle.',
            ]);
        }

        $profile->setRelation('user', $user);

        return $profile;
    }
}
