<?php

namespace DA\HR\Database\Factories;

use App\Models\User;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use DA\HR\Models\Department;
use DA\HR\Models\Designation;
use DA\HR\Models\OrgEmployee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrgEmployee>
 */
class OrgEmployeeFactory extends Factory
{
    protected $model = OrgEmployee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => function (array $attributes): int {
                return User::factory()->forTenant(
                    Tenant::query()->findOrFail($attributes['tenant_id']),
                )->create()->id;
            },
            'department_id' => function (array $attributes): int {
                return Department::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->id;
            },
            'designation_id' => function (array $attributes): int {
                return Designation::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->id;
            },
            'joining_date' => now()->toDateString(),
            'resignation_date' => null,
            'employee_type' => EmployeeType::FullTime,
            'payment_type' => PaymentType::Cash,
        ];
    }
}
