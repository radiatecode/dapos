<?php

namespace DA\HR\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->orgEmployee;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'zip' => $this->zip,
            'country' => $this->country,
            'department_id' => $profile?->department_id,
            'designation_id' => $profile?->designation_id,
            'department' => $profile?->department?->name,
            'designation' => $profile?->designation?->name,
            'joining_date' => $profile?->joining_date?->toDateString(),
            'resignation_date' => $profile?->resignation_date?->toDateString(),
            'employee_type' => $profile?->employee_type?->value,
            'employee_type_label' => $profile?->employee_type?->label(),
            'payment_type' => $profile?->payment_type?->value,
            'payment_type_label' => $profile?->payment_type?->label(),
        ];
    }
}
