<?php

namespace DA\Inventory\DTO\RawPurchase;

use Spatie\LaravelData\Data;

class RawPurchasePaymentDTO extends Data
{
    public function __construct(
        public string $amount,
        public ?string $referenceNumber,
        public ?string $note,
        public ?string $paidAt = null,
    ) {}
}
