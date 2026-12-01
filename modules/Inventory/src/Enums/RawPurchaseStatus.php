<?php

namespace DA\Inventory\Enums;

enum RawPurchaseStatus: string
{
    case Pending = 'Pending';
    case Ordered = 'Ordered';
    case Received = 'Received';

    public function label(): string
    {
        return $this->value;
    }
}
