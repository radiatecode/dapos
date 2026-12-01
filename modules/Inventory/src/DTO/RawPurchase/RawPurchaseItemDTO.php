<?php

namespace DA\Inventory\DTO\RawPurchase;

use Spatie\LaravelData\Data;

class RawPurchaseItemDTO extends Data
{
    public function __construct(
        public ?int $id,
        public int $itemId,
        public string $quantity,
        public string $unitCost,
        public string $discountAmount,
        public string $taxAmount,
    ) {}
}
