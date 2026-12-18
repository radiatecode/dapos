<?php

use App\Enums\Permission;
use App\Models\User;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use DA\HR\Models\Department;
use DA\HR\Models\Designation;
use DA\HR\Models\OrgEmployee;

function employeeProfilePayload(array $overrides = []): array
{
    return array_replace([
        'name' => 'Karim Ahmed',
        'phone' => '01700000000',
        'address' => '12 Market Road',
        'city' => 'Dhaka',
        'state' => 'Dhaka',
        'zip' => '1205',
        'country' => 'BD',
        'department_id' => null,
        'designation_id' => null,
        'joining_date' => '2026-01-01',
        'resignation_date' => null,
        'employee_type' => EmployeeType::FullTime->value,
        'payment_type' => PaymentType::Cash->value,
    ], $overrides);
}

describe('employee profile', function () {
    it('returns 401 when no token is provided', function () {
        $this->putJson('/api/v1/employees/1', employeeProfilePayload())->assertUnauthorized();
        $this->getJson('/api/v1/employees')->assertUnauthorized();
    });

    it('returns 403 when the subscription does not include hr', function () {
        $user = actingAsTenantUser(permissions: [Permission::EmployeesView]);
        $subscription = $user->tenant->subscription;
        $subscription->features = collect($subscription->features ?? [])
            ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
            ->reject(fn (string $feature): bool => $feature === Features::HR->value)
            ->values()
            ->all();
        $subscription->save();
        $user->unsetRelation('tenant');

        $this->getJson('/api/v1/employees')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });

    it('returns 403 when the user cannot view employees', function () {
        actingAsTenantUser(permissions: [Permission::UsersView]);

        $this->getJson('/api/v1/employees')
            ->assertForbidden();
    });

    it('returns 404 when the employee belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::EmployeesUpdate]);
        $outsider = User::factory()->forTenant($other)->create();

        $this->putJson('/api/v1/employees/'.$outsider->id, employeeProfilePayload())
            ->assertNotFound();
    });

    it('returns 422 when the resignation date is before the joining date', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::EmployeesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();

        $this->putJson('/api/v1/employees/'.$staff->id, employeeProfilePayload([
            'joining_date' => '2026-03-10',
            'resignation_date' => '2026-03-01',
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.resignation_date.0', 'The resignation date must be a date after or equal to the joining date.');
    });

    it('returns 422 when the department belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::EmployeesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create();
        $department = Department::factory()->create(['tenant_id' => $other->id]);

        $this->putJson('/api/v1/employees/'.$staff->id, employeeProfilePayload([
            'department_id' => $department->id,
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.department_id.0', 'The selected department is invalid.');
    });

    it('creates an employee profile and keeps a single row on the next save', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::EmployeesView, Permission::EmployeesUpdate]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Old Name']);
        $department = Department::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Kitchen']);
        $designation = Designation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cook']);

        $this->putJson('/api/v1/employees/'.$staff->id, employeeProfilePayload([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]))->assertOk()
            ->assertJsonPath('data.name', 'Karim Ahmed')
            ->assertJsonPath('data.phone', '01700000000')
            ->assertJsonPath('data.department', 'Kitchen')
            ->assertJsonPath('data.designation', 'Cook')
            ->assertJsonPath('data.employee_type_label', 'Full time');

        $this->putJson('/api/v1/employees/'.$staff->id, employeeProfilePayload([
            'name' => 'Karim Ahmed',
            'payment_type' => PaymentType::Bank->value,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]))->assertOk()
            ->assertJsonPath('data.payment_type_label', 'Bank');

        expect(OrgEmployee::query()->where('user_id', $staff->id)->count())->toBe(1);
        expect($staff->fresh()->phone)->toBe('01700000000');
    });

    it('lists a staff member who has no employee profile yet', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::EmployeesView]);
        $staff = User::factory()->forTenant($tenant)->create(['name' => 'Unassigned Staff']);

        $this->getJson('/api/v1/employees')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Unassigned Staff',
                'email' => $staff->email,
                'department' => null,
                'employee_type' => null,
            ]);
    });
});

describe('departments and designations', function () {
    it('rejects a duplicate department name in the same tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::DepartmentsCreate]);

        $this->postJson('/api/v1/departments', [
            'name' => 'Kitchen',
            'status' => 1,
        ])->assertCreated();

        $this->postJson('/api/v1/departments', [
            'name' => 'Kitchen',
            'status' => 1,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name has already been taken.');
    });

    it('returns 422 when deleting a department that an employee uses', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::DepartmentsDelete]);
        $department = Department::factory()->create(['tenant_id' => $tenant->id]);
        OrgEmployee::factory()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $department->id,
        ]);

        $this->postJson('/api/v1/departments/delete', [
            'action' => 'delete',
            'ids' => [$department->id],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.ids.0', 'This department cannot be deleted because it is used by an employee.');
    });
});
