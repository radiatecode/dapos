<?php

namespace DA\HR\DTO\Employee;

use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use Spatie\LaravelData\Data;

class EmployeeProfileDTO extends Data
{
    public function __construct(
        public string $name,
        public ?string $phone,
        public ?string $address,
        public ?string $city,
        public ?string $state,
        public ?string $zip,
        public ?string $country,
        public ?int $departmentId,
        public ?int $designationId,
        public ?string $joiningDate,
        public ?string $resignationDate,
        public EmployeeType $employeeType,
        public PaymentType $paymentType,
    ) {}
}
