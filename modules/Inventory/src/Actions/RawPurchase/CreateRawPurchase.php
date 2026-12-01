<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchaseDTO;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Services\Decimal;
use Illuminate\Support\Facades\DB;

class CreateRawPurchase
{
    public function __construct(
        private RawPurchaseWriter $writer,
        private RawPurchasePaymentWriter $payments,
    ) {}

    public function handle(RawPurchaseDTO $dto): RawPurchase
    {
        return DB::transaction(function () use ($dto): RawPurchase {
            $purchase = new RawPurchase;
            $lineTotals = $this->writer->fill($purchase, $dto, true);
            $purchase->save();
            $this->writer->syncItems($purchase, $dto, $lineTotals);

            if (Decimal::isPositive($dto->paidAmount)) {
                $this->payments->create($purchase, Decimal::normalize($dto->paidAmount), null, null);
            }

            return RawPurchase::queries()->findForDetail($purchase->id);
        });
    }
}
