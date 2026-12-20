<?php

namespace DA\HR\DTO\Salary;

use Spatie\LaravelData\Data;

class SalaryPaymentDTO extends Data
{
    public function __construct(
        public int $userId,
        public ?string $date,
        public ?int $year,
        public ?int $month,
        public ?int $week,
        public string $paidOn,
        public ?string $amount,
        public ?string $note,
        public int $deductedDays = 0,
        public ?string $payBy = null,
        public ?string $periodStart = null,
        public ?string $periodEnd = null,
    ) {}
}
