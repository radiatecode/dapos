<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchasePaymentDTO;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchasePayment;
use DA\Inventory\Services\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordRawPurchasePayment
{
    public function __construct(private RawPurchasePaymentWriter $payments) {}

    public function handle(int $rawPurchaseId, RawPurchasePaymentDTO $payment): RawPurchase
    {
        return DB::transaction(function () use ($rawPurchaseId, $payment): RawPurchase {
            $purchase = RawPurchase::queries()->findForTenant($rawPurchaseId);
            $purchase = RawPurchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if (! $purchase->authorizeAction($purchase, 'update')) {
                throw ValidationException::withMessages([
                    'raw_purchase' => 'You are not authorized to update this raw purchase.',
                ]);
            }

            $paid = RawPurchasePayment::queries()->totalForPurchase($purchase->id);
            $due = Decimal::sub($purchase->grand_total, $paid);

            if (! Decimal::isPositive($due)) {
                throw ValidationException::withMessages([
                    'amount' => 'This raw purchase has no balance due.',
                ]);
            }

            if (Decimal::compare($payment->amount, $due) === 1) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount cannot exceed the balance due.',
                ]);
            }

            $this->payments->create($purchase, $payment->amount, $payment->referenceNumber, $payment->note, $payment->paidAt);

            $paid = Decimal::add($paid, $payment->amount);
            $purchase->payment_status = RawPurchasePaymentStatus::fromAmounts(
                Decimal::normalize($purchase->grand_total),
                $paid,
            );
            $purchase->save();

            return RawPurchase::queries()->findForDetail($purchase->id);
        });
    }
}
