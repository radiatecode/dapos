<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\Models\RawPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteRawPurchase
{
    /**
     * @param  list<int|string>  $ids
     */
    public function handle(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach ($ids as $id) {
                $purchase = RawPurchase::queries()->findForTenant((int) $id);
                $purchase = RawPurchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

                if (! $purchase->authorizeAction($purchase, 'delete')) {
                    throw ValidationException::withMessages([
                        'raw_purchase' => 'You are not authorized to delete this raw purchase.',
                    ]);
                }

                $purchase->payments()->reorder()->delete();
                $purchase->delete();
            }
        });
    }
}
