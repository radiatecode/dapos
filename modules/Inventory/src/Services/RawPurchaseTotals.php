<?php

namespace DA\Inventory\Services;

use DA\Inventory\DTO\RawPurchase\RawPurchaseDTO;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use Illuminate\Validation\ValidationException;

class RawPurchaseTotals
{
    /**
     * Line total is quantity × unit cost − line discount + line tax.
     * Subtotal is the sum of quantity × unit cost.
     * Grand total is the sum of line totals − header discount, plus overall tax.
     * Overall tax is the tax percentage of that discounted line total.
     * On create, payment status follows the opening paid amount.
     *
     * @return array{subtotal: string, tax_amount: string, grand_total: string, payment_status: RawPurchasePaymentStatus, lines: list<string>}
     */
    public function calculate(RawPurchaseDTO $dto): array
    {
        $subtotal = '0.0000';
        $lineTotalsSum = '0.0000';
        $lines = [];

        foreach ($dto->items as $item) {
            $gross = Decimal::mul($item->quantity, $item->unitCost);
            $net = Decimal::sub($gross, $item->discountAmount);
            $lineTotal = Decimal::add($net, $item->taxAmount);
            $lines[] = $lineTotal;
            $subtotal = Decimal::add($subtotal, $gross);
            $lineTotalsSum = Decimal::add($lineTotalsSum, $lineTotal);
        }

        $taxable = Decimal::sub($lineTotalsSum, $dto->discountAmount);

        if (Decimal::isNegative($taxable)) {
            throw ValidationException::withMessages([
                'discount_amount' => 'The grand total cannot be negative.',
            ]);
        }

        $taxAmount = Decimal::percentOf($taxable, $dto->taxPercent);
        $grandTotal = Decimal::add($taxable, $taxAmount);

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'grand_total' => $grandTotal,
            'payment_status' => $this->paymentStatus($grandTotal, $dto->paidAmount),
            'lines' => $lines,
        ];
    }

    public function paymentStatus(string $grandTotal, string $paidAmount, string $exceedsField = 'paid_amount'): RawPurchasePaymentStatus
    {
        if (Decimal::compare($paidAmount, $grandTotal) === 1) {
            throw ValidationException::withMessages([
                $exceedsField => $exceedsField === 'grand_total'
                    ? 'The grand total cannot be less than the amount already paid.'
                    : 'The paid amount cannot exceed the grand total.',
            ]);
        }

        return RawPurchasePaymentStatus::fromAmounts($grandTotal, $paidAmount);
    }
}
