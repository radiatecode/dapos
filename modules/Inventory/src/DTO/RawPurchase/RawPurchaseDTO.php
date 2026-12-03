<?php

namespace DA\Inventory\DTO\RawPurchase;

use DA\Inventory\Enums\RawPurchaseStatus;
use Spatie\LaravelData\Data;

class RawPurchaseDTO extends Data
{
    /**
     * @param  list<RawPurchaseItemDTO>  $items
     */
    public function __construct(
        public int $supplierId,
        public int $storeId,
        public ?string $invoiceNo,
        public string $purchaseDate,
        public string $currency,
        public string $discountAmount,
        public string $taxPercent,
        public string $paidAmount,
        public RawPurchaseStatus $status,
        public ?string $remarks,
        public array $items,
    ) {}
}
