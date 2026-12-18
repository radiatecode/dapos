<?php

namespace DA\HR\Database\Factories;

use App\Models\User;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\SalaryPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalaryPayment>
 */
class SalaryPaymentFactory extends Factory
{
    protected $model = SalaryPayment::class;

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
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'period_year' => 2026,
            'period_month' => 3,
            'period_week' => null,
            'period_payable_days' => 31,
            'period_deducted_days' => 0,
            'amount' => '10000.0000',
            'payable_amount' => '310000.0000',
            'paid_on' => '2026-03-31',
            'note' => null,
        ];
    }
}
