<?php

namespace DA\Inventory\Actions\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchaseDTO;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchaseItem;
use DA\Inventory\Models\RawPurchasePayment;
use DA\Inventory\Services\RawPurchaseTotals;

class RawPurchaseWriter
{
    public function __construct(private RawPurchaseTotals $totals) {}

    /**
     * @return list<string>
     */
    public function fill(RawPurchase $purchase, RawPurchaseDTO $dto, bool $creating): array
    {
        $totals = $this->totals->calculate($dto);

        if (! $creating) {
            $totals['payment_status'] = $this->totals->paymentStatus(
                $totals['grand_total'],
                RawPurchasePayment::queries()->totalForPurchase($purchase->id),
                'grand_total',
            );
        }

        $userId = auth()->id();

        $purchase->tenant_id = auth()->user()->tenant_id;
        $purchase->supplier_id = $dto->supplierId;
        $purchase->store_id = $dto->storeId;
        $purchase->invoice_no = ($dto->invoiceNo !== null && $dto->invoiceNo !== '')
            ? $dto->invoiceNo
            : RawPurchase::queries()->nextInvoiceNumber();
        $purchase->purchase_date = $dto->purchaseDate;
        $purchase->currency = $dto->currency;
        $purchase->subtotal = $totals['subtotal'];
        $purchase->discount_amount = $dto->discountAmount;
        $purchase->tax_percent = $dto->taxPercent;
        $purchase->tax_amount = $totals['tax_amount'];
        $purchase->grand_total = $totals['grand_total'];
        $purchase->status = $dto->status;
        $purchase->payment_status = $totals['payment_status'];
        $purchase->remarks = $dto->remarks;
        $purchase->updated_by = $userId;

        if ($creating) {
            $purchase->created_by = $userId;
        }

        return $totals['lines'];
    }

    /**
     * @param  list<string>  $lineTotals
     */
    public function syncItems(RawPurchase $purchase, RawPurchaseDTO $dto, array $lineTotals): void
    {
        $existing = $purchase->items()->get()->keyBy('id');
        $retainedIds = [];

        foreach ($dto->items as $index => $item) {
            $row = ($item->id !== null && $existing->has($item->id))
                ? $existing->get($item->id)
                : new RawPurchaseItem;

            if (! $row->exists) {
                $row->purchase_order_id = $purchase->id;
            }

            $row->item_id = $item->itemId;
            $row->quantity = $item->quantity;
            $row->unit_cost = $item->unitCost;
            $row->discount_amount = $item->discountAmount;
            $row->tax_amount = $item->taxAmount;
            $row->total = $lineTotals[$index];
            $row->save();

            $retainedIds[] = $row->id;
        }

        $purchase->items()->whereNotIn('id', $retainedIds)->delete();
    }
}
