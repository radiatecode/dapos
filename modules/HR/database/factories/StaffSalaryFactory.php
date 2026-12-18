<?php

namespace DA\HR\Database\Factories;

use App\Models\User;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\StaffSalary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffSalary>
 */
class StaffSalaryFactory extends Factory
{
    protected $model = StaffSalary::class;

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
            'cycle' => SalaryCycle::Monthly,
            'amount_mode' => SalaryAmountMode::Fixed,
            'amount' => '10000.0000',
            'is_active' => true,
        ];
    }

    public function variable(): static
    {
        return $this->state(fn (array $attributes): array => [
            'amount_mode' => SalaryAmountMode::Variable,
            'amount' => null,
        ]);
    }
}
