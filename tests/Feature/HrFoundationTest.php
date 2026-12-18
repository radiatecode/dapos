<?php

use App\Enums\Permission;
use App\Models\User;
use App\Services\PermissionService;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use DA\HR\Enums\RecordStatus;
use DA\HR\Models\Department;
use DA\HR\Models\OrgEmployee;
use Illuminate\Database\QueryException;

it('stores one employee profile for a user and rejects a second profile', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->create();

    $employee = OrgEmployee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'employee_type' => EmployeeType::Contract,
        'payment_type' => PaymentType::Bank,
        'joining_date' => '2026-01-15',
    ]);

    $employee = $employee->fresh();

    expect($employee->employee_type)->toBe(EmployeeType::Contract)
        ->and($employee->payment_type)->toBe(PaymentType::Bank)
        ->and($employee->joining_date->toDateString())->toBe('2026-01-15')
        ->and($employee->user->is($user))->toBeTrue()
        ->and($user->orgEmployee->is($employee))->toBeTrue();

    $this->assertModelExists($employee);

    expect(fn () => OrgEmployee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
    ]))->toThrow(QueryException::class);
});

it('allows the same department name in another tenant and rejects it in the same tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    Department::factory()->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Sales',
        'status' => RecordStatus::Active,
    ]);

    $otherTenant = Department::factory()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Sales',
    ]);

    expect($otherTenant->fresh()->status)->toBe(RecordStatus::Active);

    expect(fn () => Department::factory()->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Sales',
    ]))->toThrow(QueryException::class);
});

it('hides departments that belong to another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $visible = Department::factory()->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Kitchen',
    ]);
    Department::factory()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Kitchen',
    ]);

    actingAsTenantUser($tenantA);

    expect(Department::query()->pluck('name')->all())->toBe(['Kitchen'])
        ->and(Department::query()->value('id'))->toBe($visible->id);
});

it('registers hr as a module feature and salary report as a report feature', function () {
    expect(Features::HR->type())->toBe('boolean')
        ->and(Features::HR->label())->toBe('HR')
        ->and(Features::moduleFeatures())->toContain(Features::HR)
        ->and(Features::SALARY_REPORT->type())->toBe('report')
        ->and(Features::SALARY_REPORT->label())->toBe('Salary (Reports)')
        ->and(Features::reportFeatures())->toContain(Features::SALARY_REPORT);
});

it('gives hr permissions to managers and keeps them off the staff role', function () {
    $catalog = app(PermissionService::class)->catalog()->keyBy('key');

    expect($catalog->get(Permission::DepartmentsView->value))->toMatchArray([
        'key' => 'departments.view',
        'name' => 'View departments',
        'group' => 'HR',
    ])->and($catalog->get(Permission::SalariesReportsView->value)['group'])->toBe('Reports');

    expect(Permission::manager())->toContain(
        Permission::DepartmentsView,
        Permission::DepartmentsCreate,
        Permission::DepartmentsUpdate,
        Permission::EmployeesUpdate,
        Permission::SalariesCreate,
        Permission::SalariesReportsView,
    )->and(Permission::manager())->not->toContain(
        Permission::DepartmentsDelete,
        Permission::SalariesDelete,
    );

    expect(Permission::staff())->not->toContain(
        Permission::DepartmentsView,
        Permission::DesignationsView,
        Permission::EmployeesView,
        Permission::SalariesView,
        Permission::SalariesReportsView,
    );

    expect(Permission::admin())->toContain(
        Permission::SalariesDelete->value,
        Permission::DepartmentsDelete->value,
    );
});
