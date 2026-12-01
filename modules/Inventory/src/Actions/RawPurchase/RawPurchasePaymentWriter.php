<?php

namespace DA\Inventory\Actions\RawPurchase;

use App\Models\User;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchasePayment;
use Illuminate\Support\Carbon;
use RuntimeException;

class RawPurchasePaymentWriter
{
    public function create(RawPurchase $purchase, string $amount, ?string $referenceNumber, ?string $note, ?string $paidAt = null): RawPurchasePayment
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new RuntimeException('Tenant context is required for raw purchases.');
        }

        $payment = new RawPurchasePayment;
        $payment->tenant_id = $purchase->tenant_id;
        $payment->raw_purchases_id = $purchase->id;
        $payment->amount = $amount;
        $payment->reference_number = $referenceNumber;
        $payment->note = $note;
        $payment->paid_at = $this->paidAt($paidAt);
        $payment->recorded_by = (int) $user->id;
        $payment->save();

        return $payment;
    }

    private function paidAt(?string $paidAt): Carbon
    {
        if ($paidAt === null || $paidAt === '') {
            return now();
        }

        return Carbon::parse($paidAt)->setTimeFrom(now());
    }
}
