<?php

namespace DA\Inventory\Http\Requests\Api\V1\RawPurchase;

use DA\Inventory\DTO\RawPurchase\RawPurchasePaymentDTO;
use DA\Inventory\Services\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRawPurchasePaymentRequest extends FormRequest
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
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'paid_at' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'The amount field is required.',
            'amount.gt' => 'The amount must be greater than zero.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $reference = $this->input('reference_number');
        $note = $this->input('note');

        $this->merge([
            'reference_number' => is_string($reference) ? (trim($reference) === '' ? null : trim($reference)) : $reference,
            'note' => is_string($note) ? (trim($note) === '' ? null : trim($note)) : $note,
        ]);
    }

    public function toDTO(): RawPurchasePaymentDTO
    {
        $validated = $this->validated();

        return new RawPurchasePaymentDTO(
            amount: Decimal::normalize($validated['amount']),
            referenceNumber: $validated['reference_number'] ?? null,
            note: $validated['note'] ?? null,
            paidAt: isset($validated['paid_at']) ? (string) $validated['paid_at'] : null,
        );
    }
}
