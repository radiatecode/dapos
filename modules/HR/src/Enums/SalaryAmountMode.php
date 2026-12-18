<?php

namespace DA\HR\Enums;

enum SalaryAmountMode: string
{
    case Fixed = 'fixed';
    case Variable = 'variable';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed',
            self::Variable => 'Variable',
        };
    }
}
