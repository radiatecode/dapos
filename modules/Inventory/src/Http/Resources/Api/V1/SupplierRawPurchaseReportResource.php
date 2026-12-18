<?php

namespace DA\Inventory\Http\Resources\Api\V1;

use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Services\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RawPurchase
 */
class SupplierRawPurchaseReportResource extends JsonResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        return [
            'invoice_no' => $this->invoice_no,
            'date' => $this->purchase_date?->toDateString(),
            'total_payment' => Decimal::normalize($this->grand_total),
            'paid' => Decimal::normalize($this->paid_amount),
            'due' => Decimal::normalize($this->due_amount),
        ];
    }
}
