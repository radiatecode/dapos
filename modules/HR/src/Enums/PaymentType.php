<?php

namespace DA\HR\Enums;

enum PaymentType: int
{
    case Cash = 1;
    case Bank = 2;
    case Mfs = 3;

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Bank => 'Bank',
            self::Mfs => 'MFS',
        };
    }
}
