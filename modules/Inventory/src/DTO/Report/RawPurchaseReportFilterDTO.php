<?php

namespace DA\Inventory\DTO\Report;

use DA\Inventory\Enums\RawPurchasePaymentStatus;
use Spatie\LaravelData\Data;

class RawPurchaseReportFilterDTO extends Data
{
    public function __construct(
        public ?string $dateFrom,
        public ?string $dateTo,
        public ?int $storeId,
        public ?int $supplierId,
        public ?RawPurchasePaymentStatus $paymentStatus,
        public ?string $search,
    ) {}
}
