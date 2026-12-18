<?php

namespace DA\HR\DTO\Department;

use DA\HR\Enums\RecordStatus;
use Spatie\LaravelData\Data;

class DepartmentDTO extends Data
{
    public function __construct(
        public string $name,
        public ?string $description,
        public RecordStatus $status,
    ) {}
}
