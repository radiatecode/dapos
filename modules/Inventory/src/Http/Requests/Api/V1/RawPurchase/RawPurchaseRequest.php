<?php

namespace DA\Inventory\Http\Requests\Api\V1\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchaseDTO;
use DA\Inventory\DTO\RawPurchase\RawPurchaseItemDTO;
use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Services\Decimal;
use DA\Inventory\Services\RawPurchaseTotals;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

abstract class RawPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = auth()->user()->tenant_id;

        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'store_id' => [
                'required',
                'integer',
                Rule::exists('stores', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'invoice_no' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('raw_purchases', 'invoice_no')
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId))
                    ->ignore($this->route('id')),
            ],
            'purchase_date' => ['required', 'date'],
            'currency' => [
                'required',
                'string',
                'size:3',
                Rule::exists('currencies', 'code')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'discount_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,4'],
            'tax_percent' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'tax_amount' => ['missing'],
            'paid_amount' => $this->isMethod('POST')
                ? ['sometimes', 'numeric', 'min:0', 'decimal:0,4']
                : ['missing'],
            'status' => ['sometimes', Rule::enum(RawPurchaseStatus::class)],
            'payment_status' => ['missing'],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => $this->isMethod('POST')
                ? ['prohibited']
                : [
                    'nullable',
                    'integer',
                    Rule::exists('raw_purchase_items', 'id')->where(
                        fn ($query) => $query->where('purchase_order_id', $this->route('id')),
                    ),
                ],
            'items.*.item_id' => [
                'required',
                'integer',
                Rule::exists('items', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.discount_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.tax_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,4'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'The supplier field is required.',
            'supplier_id.exists' => 'The selected supplier is invalid.',
            'store_id.required' => 'The store field is required.',
            'store_id.exists' => 'The selected store is invalid.',
            'invoice_no.unique' => 'The invoice number has already been taken.',
            'purchase_date.required' => 'The purchase date field is required.',
            'currency.required' => 'The currency field is required.',
            'currency.exists' => 'The selected currency is invalid.',
            'status.enum' => 'The selected status is invalid.',
            'payment_status.missing' => 'The payment status is calculated from payments.',
            'tax_amount.missing' => 'The tax amount is calculated from the tax percentage.',
            'paid_amount.missing' => 'The paid amount field must be missing.',
            'items.required' => 'At least one raw purchase item is required.',
            'items.min' => 'At least one raw purchase item is required.',
            'items.*.id.prohibited' => 'A line id cannot be sent when creating a raw purchase.',
            'items.*.id.exists' => 'The selected line does not belong to this raw purchase.',
            'items.*.item_id.required' => 'The item field is required.',
            'items.*.item_id.exists' => 'The selected item is invalid.',
            'items.*.quantity.required' => 'The quantity field is required.',
            'items.*.quantity.gt' => 'The quantity must be greater than 0.',
            'items.*.discount_amount' => 'The discount cannot exceed the line amount.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $invoiceNo = $this->input('invoice_no');
        $currency = $this->input('currency');

        $this->merge([
            'invoice_no' => is_string($invoiceNo) ? (trim($invoiceNo) === '' ? null : trim($invoiceNo)) : $invoiceNo,
            'currency' => is_string($currency) ? strtoupper(trim($currency)) : $currency,
            'remarks' => is_string($this->input('remarks')) ? (trim($this->input('remarks')) === '' ? null : trim($this->input('remarks'))) : $this->input('remarks'),
        ]);
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $seenItemIds = [];

                foreach ($this->input('items', []) as $index => $item) {
                    $itemId = (int) ($item['item_id'] ?? 0);

                    if ($itemId !== 0 && isset($seenItemIds[$itemId])) {
                        $validator->errors()->add(
                            "items.{$index}.item_id",
                            'This item is already added in the line.',
                        );
                    }

                    $seenItemIds[$itemId] = true;

                    $gross = bcmul($this->money($item['quantity'] ?? 0), $this->money($item['unit_cost'] ?? 0), 4);
                    $discount = $this->money($item['discount_amount'] ?? 0);

                    if (bccomp($discount, $gross, 4) === 1) {
                        $validator->errors()->add(
                            "items.{$index}.discount_amount",
                            'The discount cannot exceed the line amount.',
                        );
                    }
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                try {
                    app(RawPurchaseTotals::class)->calculate($this->toDTO());
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }
            },
        ];
    }

    public function toDTO(): RawPurchaseDTO
    {
        $validated = $this->validated();

        return new RawPurchaseDTO(
            supplierId: (int) $validated['supplier_id'],
            storeId: (int) $validated['store_id'],
            invoiceNo: $validated['invoice_no'] ?? null,
            purchaseDate: $validated['purchase_date'],
            currency: $validated['currency'],
            discountAmount: $this->money($validated['discount_amount'] ?? 0),
            taxPercent: $this->money($validated['tax_percent'] ?? 0),
            paidAmount: $this->money($validated['paid_amount'] ?? 0),
            status: isset($validated['status'])
                ? RawPurchaseStatus::from($validated['status'])
                : RawPurchaseStatus::Pending,
            remarks: $validated['remarks'] ?? null,
            items: array_map(
                fn (array $item): RawPurchaseItemDTO => new RawPurchaseItemDTO(
                    id: isset($item['id']) ? (int) $item['id'] : null,
                    itemId: (int) $item['item_id'],
                    quantity: $this->money($item['quantity']),
                    unitCost: $this->money($item['unit_cost']),
                    discountAmount: $this->money($item['discount_amount'] ?? 0),
                    taxAmount: $this->money($item['tax_amount'] ?? 0),
                ),
                $validated['items'],
            ),
        );
    }

    private function money(mixed $value): string
    {
        return Decimal::normalize($value);
    }
}
