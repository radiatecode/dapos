<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchaseDTO;
use DA\Inventory\Models\RawPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateRawPurchase
{
    public function __construct(private RawPurchaseWriter $writer) {}

    public function handle(int $id, RawPurchaseDTO $dto): RawPurchase
    {
        return DB::transaction(function () use ($id, $dto): RawPurchase {
            $purchase = RawPurchase::queries()->findForTenant($id);
            $purchase = RawPurchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if (! $purchase->authorizeAction($purchase, 'update')) {
                throw ValidationException::withMessages([
                    'raw_purchase' => 'You are not authorized to update this raw purchase.',
                ]);
            }

            $lineTotals = $this->writer->fill($purchase, $dto, false);
            $purchase->save();
            $this->writer->syncItems($purchase, $dto, $lineTotals);

            return RawPurchase::queries()->findForDetail($purchase->id);
        });
    }
}
