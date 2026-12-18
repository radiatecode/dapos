<?php

namespace DA\HR\DTO\Salary;

use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use Spatie\LaravelData\Data;

class StaffSalaryDTO extends Data
{
    public function __construct(
        public SalaryCycle $cycle,
        public SalaryAmountMode $amountMode,
        public ?string $amount,
        public bool $isActive,
    ) {}
}
