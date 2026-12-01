<?php

namespace DA\Inventory\Models\Queries;

use DA\Inventory\Services\Decimal;

class RawPurchasePaymentQueries extends BaseQueries
{
    public function totalForPurchase(int $rawPurchaseId): string
    {
        return Decimal::normalize(
            $this->eloquentBuilder()
                ->where('raw_purchases_id', $rawPurchaseId)
                ->sum('amount'),
        );
    }
}
