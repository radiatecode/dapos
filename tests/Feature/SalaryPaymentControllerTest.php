<?php

use App\Enums\Permission;
use App\Models\User;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\SalaryPayment;
use DA\HR\Models\StaffSalary;

function giveSalary(User $staff, array $overrides = []): StaffSalary
{
    return StaffSalary::factory()->create(array_replace([
        'tenant_id' => $staff->tenant_id,
        'user_id' => $staff->id,
        'cycle' => SalaryCycle::Monthly,
        'amount_mode' => SalaryAmountMode::Fixed,
        'amount' => '15000.0000',
        'is_active' => true,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function paymentPayload(User $staff, array $overrides = []): array
{
    return array_replace([
        'user_id' => $staff->id,
        'year' => 2026,
        'month' => 3,
        'paid_on' => '2026-03-31',
    ], $overrides);
}

describe('salary payments', function () {
    it('returns 401 when no token is provided', function () {
        $this->getJson('/api/v1/salary-payments')->assertUnauthorized();
        $this->postJson('/api/v1/salary-payments', [])->assertUnauthorized();
        $this->getJson('/api/v1/salary-payments/bulk')->assertUnauthorized();
        $this->postJson('/api/v1/salary-payments/bulk', [])->assertUnauthorized();
        $this->postJson('/api/v1/salary-payments/delete', [])->assertUnauthorized();
        $this->getJson('/api/v1/salary-payments/1')->assertUnauthorized();
        $this->putJson('/api/v1/salary-payments/1', [])->assertUnauthorized();
    });

    it('returns 403 when the subscription does not include hr', function () {
        $user = actingAsTenantUser(permissions: [Permission::SalariesView, Permission::SalariesCreate]);
        $subscription = $user->tenant->subscription;
        $subscription->features = collect($subscription->features ?? [])
            ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
            ->reject(fn (string $feature): bool => $feature === Features::HR->value)
            ->values()
            ->all();
        $subscription->save();
        $user->unsetRelation('tenant');

        $this->getJson('/api/v1/salary-payments')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });

    it('returns 404 when the staff member belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $outsider = User::factory()->forTenant($other)->create();
        giveSalary($outsider);

        $this->postJson('/api/v1/salary-payments', paymentPayload($outsider))
            ->assertNotFound();
    });

    it('stores the profile amount for a fixed salary and ignores the amount sent by the client', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Fixed Staff']);
        giveSalary($staff);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'amount' => '1',
            'note' => 'March',
        ]))->assertCreated()
            ->assertJsonPath('data.amount', '15000.0000')
            ->assertJsonPath('data.staff_name', 'Fixed Staff')
            ->assertJsonPath('data.cycle', 'monthly')
            ->assertJsonPath('data.period_start', '2026-03-01')
            ->assertJsonPath('data.period_end', '2026-03-31')
            ->assertJsonPath('data.period_label', '1 Mar 2026 – 31 Mar 2026')
            ->assertJsonPath('data.period_deducted_days', 0)
            ->assertJsonPath('data.period_payable_days', 31)
            ->assertJsonPath('data.payable_amount', '15000.0000')
            ->assertJsonPath('data.paid_on', '2026-03-31');

        expect(SalaryPayment::query()->where('user_id', $staff->id)->value('amount'))->toBe('15000.0000');
    });

    it('requires an amount greater than zero for a variable salary', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff, [
            'amount_mode' => SalaryAmountMode::Variable,
            'amount' => null,
        ]);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff))
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'The amount field is required.');

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, ['amount' => '0']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'The amount field must be greater than 0.');
    });

    it('rejects the same period a second time', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff, [
            'cycle' => SalaryCycle::Weekly,
            'amount' => '3000.0000',
        ]);

        $payload = paymentPayload($staff, ['week' => 2, 'paid_on' => '2026-03-14']);

        $this->postJson('/api/v1/salary-payments', $payload)->assertCreated();

        $this->postJson('/api/v1/salary-payments', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'This period is already paid.');
    });

    it('rejects a daily date that falls inside an already paid week', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate, Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff, [
            'cycle' => SalaryCycle::Weekly,
            'amount' => '3000.0000',
        ]);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'week' => 2,
            'paid_on' => '2026-03-14',
        ]))->assertCreated();

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', [
            'cycle' => SalaryCycle::Daily->value,
            'amount_mode' => SalaryAmountMode::Fixed->value,
            'amount' => '500',
            'is_active' => true,
        ])->assertOk();

        $this->postJson('/api/v1/salary-payments', [
            'user_id' => $staff->id,
            'date' => '2026-03-10',
            'paid_on' => '2026-03-10',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'This period is already paid.');
    });

    it('rejects a month when any day in that month is already paid', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate, Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff, [
            'cycle' => SalaryCycle::Daily,
            'amount' => '500.0000',
        ]);

        $this->postJson('/api/v1/salary-payments', [
            'user_id' => $staff->id,
            'date' => '2026-03-10',
            'paid_on' => '2026-03-10',
        ])->assertCreated();

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', [
            'cycle' => SalaryCycle::Monthly->value,
            'amount_mode' => SalaryAmountMode::Fixed->value,
            'amount' => '15000',
            'is_active' => true,
        ])->assertOk();

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff))
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'This period is already paid.');
    });

    it('allows the same period again after the payment is deleted', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate, Permission::SalariesDelete]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff);

        $created = $this->postJson('/api/v1/salary-payments', paymentPayload($staff))
            ->assertCreated();

        $this->postJson('/api/v1/salary-payments/delete', [
            'action' => 'delete',
            'ids' => [$created->json('data.id')],
        ])->assertOk();

        expect(SalaryPayment::query()->where('user_id', $staff->id)->count())->toBe(0);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff))->assertCreated();
    });

    it('lists active staff for the selected cycle and marks a period that is already paid', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);

        $payable = User::factory()->forTenant($tenant)->create(['name' => 'Payable Staff']);
        $variable = User::factory()->forTenant($tenant)->create(['name' => 'Variable Staff']);
        $inactive = User::factory()->forTenant($tenant)->create(['name' => 'Inactive Staff']);
        $paid = User::factory()->forTenant($tenant)->create(['name' => 'Paid Staff']);
        $monthly = User::factory()->forTenant($tenant)->create(['name' => 'Monthly Staff']);

        giveSalary($payable, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);
        giveSalary($variable, [
            'cycle' => SalaryCycle::Weekly,
            'amount_mode' => SalaryAmountMode::Variable,
            'amount' => null,
        ]);
        giveSalary($inactive, [
            'cycle' => SalaryCycle::Weekly,
            'amount' => '2000.0000',
            'is_active' => false,
        ]);
        giveSalary($paid, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);
        giveSalary($monthly, ['cycle' => SalaryCycle::Monthly, 'amount' => '9000.0000']);

        $this->postJson('/api/v1/salary-payments', paymentPayload($paid, [
            'week' => 2,
            'paid_on' => '2026-03-14',
        ]))->assertCreated();

        $listed = $this->getJson('/api/v1/salary-payments/bulk?'.http_build_query([
            'cycle' => 'weekly',
            'year' => 2026,
            'month' => 3,
            'week' => 2,
        ]))->assertOk()
            ->assertJsonPath('data.period.period_start', '2026-03-08')
            ->assertJsonPath('data.period.period_end', '2026-03-14');

        $names = collect($listed->json('data.employees'))->pluck('name')->all();

        expect($names)->toContain('Payable Staff');
        expect($names)->toContain('Variable Staff');
        expect($names)->toContain('Paid Staff');
        expect($names)->not->toContain('Inactive Staff');
        expect($names)->not->toContain('Monthly Staff');
        expect(collect($listed->json('data.employees'))->firstWhere('name', 'Paid Staff')['already_paid'])->toBeTrue();
        expect(collect($listed->json('data.employees'))->firstWhere('name', 'Variable Staff')['amount_mode'])->toBe('variable');
    });

    it('pays only the selected staff and uses the entered amount for a variable salary', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);

        $fixed = User::factory()->forTenant($tenant)->create(['name' => 'Fixed Staff']);
        $variable = User::factory()->forTenant($tenant)->create(['name' => 'Variable Staff']);
        $leftOut = User::factory()->forTenant($tenant)->create(['name' => 'Left Out']);

        giveSalary($fixed, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);
        giveSalary($variable, [
            'cycle' => SalaryCycle::Weekly,
            'amount_mode' => SalaryAmountMode::Variable,
            'amount' => null,
        ]);
        giveSalary($leftOut, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);

        $this->postJson('/api/v1/salary-payments/bulk', [
            'cycle' => 'weekly',
            'year' => 2026,
            'month' => 3,
            'week' => 2,
            'paid_on' => '2026-03-14',
            'employees' => [
                ['user_id' => $variable->id],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.employees.0', 'Enter an amount for Variable Staff.');

        $posted = $this->postJson('/api/v1/salary-payments/bulk', [
            'cycle' => 'weekly',
            'year' => 2026,
            'month' => 3,
            'week' => 2,
            'paid_on' => '2026-03-14',
            'employees' => [
                ['user_id' => $fixed->id, 'amount' => '1', 'deducted_days' => 2],
                ['user_id' => $variable->id, 'amount' => '750', 'deducted_days' => 1],
            ],
        ])->assertCreated();

        $created = $posted->json('data.created');
        $createdRows = isset($created['data']) ? $created['data'] : $created;

        expect(collect($createdRows)->pluck('staff_name')->all())->toBe(['Fixed Staff', 'Variable Staff']);
        expect(SalaryPayment::query()->where('user_id', $fixed->id)->value('amount'))->toBe('2000.0000');
        expect(SalaryPayment::query()->where('user_id', $fixed->id)->value('payable_amount'))->toBe('10000.0000');
        expect(SalaryPayment::query()->where('user_id', $variable->id)->value('amount'))->toBe('750.0000');
        expect(SalaryPayment::query()->where('user_id', $variable->id)->value('payable_amount'))->toBe('4500.0000');
        expect(SalaryPayment::query()->where('user_id', $leftOut->id)->count())->toBe(0);
    });

    it('saves nothing when one selected employee cannot be paid for the period', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);

        $payable = User::factory()->forTenant($tenant)->create(['name' => 'Payable Staff']);
        $paid = User::factory()->forTenant($tenant)->create(['name' => 'Paid Staff']);
        $monthly = User::factory()->forTenant($tenant)->create(['name' => 'Monthly Staff']);

        giveSalary($payable, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);
        giveSalary($paid, ['cycle' => SalaryCycle::Weekly, 'amount' => '2000.0000']);
        giveSalary($monthly, ['cycle' => SalaryCycle::Monthly, 'amount' => '9000.0000']);

        $this->postJson('/api/v1/salary-payments', paymentPayload($paid, [
            'week' => 2,
            'paid_on' => '2026-03-14',
        ]))->assertCreated();

        $this->postJson('/api/v1/salary-payments/bulk', [
            'cycle' => 'weekly',
            'year' => 2026,
            'month' => 3,
            'week' => 2,
            'paid_on' => '2026-03-14',
            'employees' => [
                ['user_id' => $payable->id],
                ['user_id' => $paid->id],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'This period is already paid.');

        expect(SalaryPayment::query()->where('user_id', $payable->id)->count())->toBe(0);

        $this->postJson('/api/v1/salary-payments/bulk', [
            'cycle' => 'weekly',
            'year' => 2026,
            'month' => 3,
            'week' => 2,
            'paid_on' => '2026-03-14',
            'employees' => [
                ['user_id' => $payable->id],
                ['user_id' => $monthly->id],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.employees.0', 'Monthly Staff is not on this salary cycle.');

        expect(SalaryPayment::query()->where('user_id', $payable->id)->count())->toBe(0);
    });

    it('updates the amount, paid date, and note without changing the period', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate, Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff);

        $created = $this->postJson('/api/v1/salary-payments', paymentPayload($staff))->assertCreated();
        $id = $created->json('data.id');

        $this->putJson('/api/v1/salary-payments/'.$id, [
            'amount' => '17500',
            'paid_on' => '2026-04-02',
            'note' => 'Adjusted',
        ])->assertOk()
            ->assertJsonPath('data.amount', '17500.0000')
            ->assertJsonPath('data.paid_on', '2026-04-02')
            ->assertJsonPath('data.note', 'Adjusted')
            ->assertJsonPath('data.period_start', '2026-03-01')
            ->assertJsonPath('data.period_end', '2026-03-31')
            ->assertJsonPath('data.period_payable_days', 31)
            ->assertJsonPath('data.payable_amount', '17500.0000')
            ->assertJsonPath('data.user_id', $staff->id);
    });

    it('uses the daily rate for a fixed monthly salary and rejects a deduction longer than the period', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'deducted_days' => 32,
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.deducted_days.0', 'The deducted days cannot be more than 31 days in this period.');

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'deducted_days' => 2,
        ]))->assertCreated()
            ->assertJsonPath('data.amount', '15000.0000')
            ->assertJsonPath('data.period_deducted_days', 2)
            ->assertJsonPath('data.period_payable_days', 29)
            ->assertJsonPath('data.payable_amount', '14032.2581');
    });

    it('pays one week or a custom range of a monthly salary without paying the whole month', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesCreate]);
        $staff = User::factory()->forTenant($tenant)->create();
        giveSalary($staff, ['amount' => '30000.0000']);

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'month' => 12,
            'pay_by' => 'week',
            'week' => 2,
            'paid_on' => '2026-12-14',
        ]))->assertCreated()
            ->assertJsonPath('data.cycle', 'monthly')
            ->assertJsonPath('data.period_start', '2026-12-08')
            ->assertJsonPath('data.period_end', '2026-12-14')
            ->assertJsonPath('data.period_week', 2)
            ->assertJsonPath('data.period_payable_days', 7)
            ->assertJsonPath('data.amount', '30000.0000')
            ->assertJsonPath('data.payable_amount', '6774.1935');

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'month' => 12,
            'pay_by' => 'range',
            'period_start' => '2026-12-20',
            'period_end' => '2026-12-22',
            'paid_on' => '2026-12-22',
        ]))->assertCreated()
            ->assertJsonPath('data.period_start', '2026-12-20')
            ->assertJsonPath('data.period_end', '2026-12-22')
            ->assertJsonPath('data.period_payable_days', 3)
            ->assertJsonPath('data.payable_amount', '2903.2258');

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'month' => 12,
            'pay_by' => 'range',
            'period_start' => '2026-11-30',
            'period_end' => '2026-12-02',
            'paid_on' => '2026-12-02',
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.period_start.0', 'The custom range must stay inside the selected month.');

        $this->postJson('/api/v1/salary-payments', paymentPayload($staff, [
            'month' => 12,
            'pay_by' => 'week',
            'week' => 2,
            'paid_on' => '2026-12-14',
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'This period is already paid.');
    });
});
