<?php

namespace DA\Inventory\Http\Requests\Api\V1\RawPurchase;

use DA\Inventory\Enums\RawPurchaseStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRawPurchaseStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(RawPurchaseStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'The status field is required.',
            'status.enum' => 'The selected status is invalid.',
        ];
    }

    public function status(): RawPurchaseStatus
    {
        return RawPurchaseStatus::from($this->validated('status'));
    }
}
