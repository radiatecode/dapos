<?php

namespace DA\HR\Enums;

enum EmployeeType: int
{
    case FullTime = 1;
    case PartTime = 2;
    case Contract = 3;
    case Internship = 4;

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Full time',
            self::PartTime => 'Part time',
            self::Contract => 'Contract',
            self::Internship => 'Internship',
        };
    }
}
