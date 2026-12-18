<?php

namespace DA\HR\DTO\Report;

use DA\HR\Enums\SalaryCycle;
use Spatie\LaravelData\Data;

class SalaryReportFilterDTO extends Data
{
    public function __construct(
        public ?string $periodFrom,
        public ?string $periodTo,
        public ?string $paidFrom,
        public ?string $paidTo,
        public ?int $userId,
        public ?SalaryCycle $cycle,
        public ?int $year,
        public ?int $month,
        public ?int $week,
    ) {}
}
