<?php

use App\Enums\Permission;
use App\Models\User;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\StaffSalary;

function salaryPayload(array $overrides = []): array
{
    return array_replace([
        'cycle' => SalaryCycle::Monthly->value,
        'amount_mode' => SalaryAmountMode::Fixed->value,
        'amount' => '15000',
        'is_active' => true,
    ], $overrides);
}

describe('salary setup', function () {
    it('returns 401 when no token is provided', function () {
        $this->getJson('/api/v1/staff-salaries')->assertUnauthorized();
        $this->getJson('/api/v1/users/1/salary')->assertUnauthorized();
        $this->putJson('/api/v1/users/1/salary', salaryPayload())->assertUnauthorized();
        $this->getJson('/api/v1/salary-periods/preview')->assertUnauthorized();
    });

    it('returns 403 when the subscription does not include hr', function () {
        $user = actingAsTenantUser(permissions: [Permission::SalariesView]);
        $subscription = $user->tenant->subscription;
        $subscription->features = collect($subscription->features ?? [])
            ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
            ->reject(fn (string $feature): bool => $feature === Features::HR->value)
            ->values()
            ->all();
        $subscription->save();
        $user->unsetRelation('tenant');

        $this->getJson('/api/v1/staff-salaries')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });

    it('returns 404 when the staff member belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesUpdate]);
        $outsider = User::factory()->forTenant($other)->create();

        $this->putJson('/api/v1/users/'.$outsider->id.'/salary', salaryPayload())
            ->assertNotFound();
    });

    it('returns 422 when a fixed salary has no amount', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', salaryPayload([
            'amount' => null,
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'The amount field is required.');
    });

    it('stores the fixed amount and replaces it with an empty amount when the salary becomes variable', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesView, Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Salary Staff']);

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', salaryPayload())
            ->assertOk()
            ->assertJsonPath('data.cycle', 'monthly')
            ->assertJsonPath('data.amount_mode', 'fixed')
            ->assertJsonPath('data.amount', '15000.0000')
            ->assertJsonPath('data.is_active', true);

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', salaryPayload([
            'cycle' => SalaryCycle::Weekly->value,
            'amount_mode' => SalaryAmountMode::Variable->value,
            'amount' => '999',
        ]))->assertOk()
            ->assertJsonPath('data.cycle', 'weekly')
            ->assertJsonPath('data.amount_mode', 'variable')
            ->assertJsonPath('data.amount', null);

        expect(StaffSalary::query()->where('user_id', $staff->id)->count())->toBe(1);
    });

    it('lists a staff member who has no salary yet', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesView]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Unpaid Staff']);

        $this->getJson('/api/v1/staff-salaries')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Unpaid Staff',
                'email' => $staff->email,
                'cycle' => null,
                'amount' => null,
            ]);
    });

    it('returns one staff member salary setup and hides another tenant', function () {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::SalariesView, Permission::SalariesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Profile Staff']);
        $outsider = User::factory()->forTenant($other)->create();

        $this->getJson('/api/v1/users/'.$staff->id.'/salary')
            ->assertOk()
            ->assertJsonPath('data.name', 'Profile Staff')
            ->assertJsonPath('data.cycle', null)
            ->assertJsonPath('data.amount', null);

        $this->putJson('/api/v1/users/'.$staff->id.'/salary', salaryPayload())
            ->assertOk();

        $this->getJson('/api/v1/users/'.$staff->id.'/salary')
            ->assertOk()
            ->assertJsonPath('data.cycle', 'monthly')
            ->assertJsonPath('data.amount_mode', 'fixed')
            ->assertJsonPath('data.amount', '15000.0000')
            ->assertJsonPath('data.is_active', true);

        $this->getJson('/api/v1/users/'.$outsider->id.'/salary')
            ->assertNotFound();
    });
});

describe('salary period preview', function () {
    beforeEach(function () {
        actingAsTenantUser(permissions: [Permission::SalariesView]);
    });

    it('returns 8 March through 14 March for week 2 of March 2026', function () {
        $this->getJson('/api/v1/salary-periods/preview?cycle=weekly&year=2026&month=3&week=2')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-03-08')
            ->assertJsonPath('data.period_end', '2026-03-14')
            ->assertJsonPath('data.label', '8 Mar 2026 – 14 Mar 2026')
            ->assertJsonPath('data.period_days', 7);
    });

    it('returns 422 for week 5 of February 2026', function () {
        $this->getJson('/api/v1/salary-periods/preview?cycle=weekly&year=2026&month=2&week=5')
            ->assertUnprocessable()
            ->assertJsonPath('errors.week.0', 'The selected week is not in this month.');
    });

    it('returns 29 March through 31 March for week 5 of March 2026', function () {
        $this->getJson('/api/v1/salary-periods/preview?cycle=weekly&year=2026&month=3&week=5')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-03-29')
            ->assertJsonPath('data.period_end', '2026-03-31');
    });

    it('returns the same start and end for a daily period', function () {
        $this->getJson('/api/v1/salary-periods/preview?cycle=daily&date=2026-03-08')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-03-08')
            ->assertJsonPath('data.period_end', '2026-03-08')
            ->assertJsonPath('data.label', '8 Mar 2026');
    });

    it('returns the first and last day for a monthly period', function () {
        $this->getJson('/api/v1/salary-periods/preview?cycle=monthly&year=2026&month=2')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-02-01')
            ->assertJsonPath('data.period_end', '2026-02-28');
    });
});
