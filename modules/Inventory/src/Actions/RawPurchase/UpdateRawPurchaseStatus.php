<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Models\RawPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateRawPurchaseStatus
{
    public function handle(int $id, RawPurchaseStatus $status): RawPurchase
    {
        return DB::transaction(function () use ($id, $status): RawPurchase {
            $purchase = RawPurchase::queries()->findForTenant($id);
            $purchase = RawPurchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if (! $purchase->authorizeAction($purchase, 'update')) {
                throw ValidationException::withMessages([
                    'raw_purchase' => 'You are not authorized to update this raw purchase.',
                ]);
            }

            $purchase->status = $status;
            $purchase->updated_by = auth()->id();
            $purchase->save();

            return RawPurchase::queries()->findForDetail($purchase->id);
        });
    }
}
