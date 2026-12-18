<?php

namespace DA\HR\DTO\Salary;

use Spatie\LaravelData\Data;

class UpdateSalaryPaymentDTO extends Data
{
    public function __construct(
        public string $amount,
        public string $paidOn,
        public ?string $note,
        public ?int $deductedDays = null,
    ) {}
}
