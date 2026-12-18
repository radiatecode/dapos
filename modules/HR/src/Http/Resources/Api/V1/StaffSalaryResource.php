<?php

namespace DA\HR\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class StaffSalaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $salary = $this->staffSalary;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'cycle' => $salary?->cycle?->value,
            'cycle_label' => $salary?->cycle?->label(),
            'amount_mode' => $salary?->amount_mode?->value,
            'amount_mode_label' => $salary?->amount_mode?->label(),
            'amount' => $salary?->amount,
            'is_active' => $salary?->is_active,
        ];
    }
}
