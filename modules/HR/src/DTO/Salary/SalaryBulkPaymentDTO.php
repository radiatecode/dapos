<?php

namespace DA\HR\DTO\Salary;

use DA\HR\Enums\SalaryCycle;
use Spatie\LaravelData\Data;

class SalaryBulkPaymentDTO extends Data
{
    /**
     * @param  list<array{user_id: int, amount: string|null}>  $employees
     */
    public function __construct(
        public SalaryCycle $cycle,
        public ?string $date,
        public ?int $year,
        public ?int $month,
        public ?int $week,
        public ?string $paidOn,
        public array $employees = [],
    ) {}
}
