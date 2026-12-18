<?php

namespace DA\HR\DTO\Designation;

use DA\HR\Enums\RecordStatus;
use Spatie\LaravelData\Data;

class DesignationDTO extends Data
{
    public function __construct(
        public string $name,
        public ?string $description,
        public RecordStatus $status,
    ) {}
}
