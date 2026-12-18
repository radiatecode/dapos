<?php

namespace DA\HR\Http\Resources\Api\V1;

use DA\HR\Models\SalaryPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalaryPayment
 */
class SalaryPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'staff_name' => $this->user?->name,
            'cycle' => $this->cycle->value,
            'cycle_label' => $this->cycle->label(),
            'amount_mode' => $this->amount_mode->value,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'period_label' => $this->periodLabel(),
            'period_year' => $this->period_year,
            'period_month' => $this->period_month,
            'period_week' => $this->period_week,
            'period_payable_days' => $this->period_payable_days,
            'period_deducted_days' => $this->period_deducted_days,
            'amount' => $this->amount,
            'payable_amount' => $this->payable_amount,
            'paid_on' => $this->paid_on?->toDateString(),
            'note' => $this->note,
        ];
    }
}
