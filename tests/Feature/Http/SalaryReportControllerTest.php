<?php

use App\Enums\Permission;
use App\Models\User;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\Department;
use DA\HR\Models\Designation;
use DA\HR\Models\OrgEmployee;
use DA\HR\Models\SalaryPayment;
use DA\HR\Supports\Reports\SalaryReportExcelExport;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Facades\Excel;

function allowSalaryReport(User $user): User
{
    $user->unsetRelation('tenant');
    $subscription = $user->tenant->subscription;
    $features = collect($subscription->features ?? [])
        ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
        ->push(Features::SALARY_REPORT->value)
        ->unique()
        ->values()
        ->all();
    $subscription->features = $features;
    $subscription->save();

    return $user;
}

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function (string $uri) {
        $this->getJson($uri)->assertUnauthorized();
    })->with([
        '/api/v1/reports/salaries',
        '/api/v1/reports/salaries/summary',
        '/api/v1/reports/salaries/export/pdf',
        '/api/v1/reports/salaries/export/excel',
    ]);

    it('returns 403 when the user cannot view salary reports', function () {
        actingAsTenantUser(permissions: [Permission::SalariesView]);

        $this->getJson('/api/v1/reports/salaries')->assertForbidden();
    });

    it('returns 403 when the subscription does not include the salary report', function () {
        actingAsTenantUser(permissions: [Permission::SalariesReportsView]);

        $this->getJson('/api/v1/reports/salaries')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });
});

describe('with recorded salary payments', function () {
    beforeEach(function () {
        $this->user = allowSalaryReport(actingAsTenantUser(permissions: [Permission::SalariesReportsView]));
        $tenantId = (int) $this->user->tenant_id;

        $department = Department::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Kitchen',
        ]);
        $designation = Designation::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Cook',
        ]);
        $this->mina = User::factory()->forTenant($this->user->tenant)->create([
            'name' => 'Mina Chowdhury',
        ]);
        OrgEmployee::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $this->mina->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
        $this->rafi = User::factory()->forTenant($this->user->tenant)->create([
            'name' => 'Rafi Ahmed',
        ]);

        SalaryPayment::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $this->mina->id,
            'cycle' => SalaryCycle::Monthly,
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'period_year' => 2026,
            'period_month' => 3,
            'period_week' => null,
            'period_payable_days' => 29,
            'period_deducted_days' => 2,
            'amount' => '10.0000',
            'payable_amount' => '100.0000',
            'paid_on' => '2026-03-31',
        ]);
        SalaryPayment::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $this->mina->id,
            'cycle' => SalaryCycle::Monthly,
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'period_year' => 2026,
            'period_month' => 4,
            'period_week' => null,
            'period_payable_days' => 30,
            'period_deducted_days' => 0,
            'amount' => '10.0000',
            'payable_amount' => '50.0000',
            'paid_on' => '2026-04-05',
        ]);
        SalaryPayment::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $this->rafi->id,
            'cycle' => SalaryCycle::Weekly,
            'period_start' => '2026-02-08',
            'period_end' => '2026-02-14',
            'period_year' => 2026,
            'period_month' => 2,
            'period_week' => 2,
            'period_payable_days' => 7,
            'period_deducted_days' => 0,
            'amount' => '25.0000',
            'payable_amount' => '25.0000',
            'paid_on' => '2026-02-14',
        ]);

        Model::withoutEvents(function (): void {
            $otherTenant = Tenant::factory()->create();

            SalaryPayment::factory()->create([
                'tenant_id' => $otherTenant->id,
                'period_start' => '2026-03-01',
                'period_end' => '2026-03-31',
                'payable_amount' => '500.0000',
                'paid_on' => '2026-03-31',
            ]);
        });
    });

    it('totals payable amounts and keeps another tenant out of the report', function () {
        $this->getJson('/api/v1/reports/salaries')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.staff_name', 'Mina Chowdhury')
            ->assertJsonPath('data.0.department', 'Kitchen')
            ->assertJsonPath('data.0.designation', 'Cook')
            ->assertJsonPath('data.0.payable_amount', '50.0000')
            ->assertJsonPath('data.0.amount', '10.0000')
            ->assertJsonMissing(['payable_amount' => '500.0000']);

        $summary = $this->getJson('/api/v1/reports/salaries/summary')->assertOk();
        $staff = collect($summary->json('data.staff'))->keyBy('name');

        $summary->assertJsonPath('data.payment_count', 3)
            ->assertJsonPath('data.total_amount', '175.0000');

        expect($staff->get('Mina Chowdhury'))->toMatchArray([
            'department' => 'Kitchen',
            'designation' => 'Cook',
            'payment_count' => 2,
            'total_amount' => '150.0000',
        ])->and($staff->get('Rafi Ahmed')['total_amount'])->toBe('25.0000')
            ->and($staff->has('Foreign payroll'))->toBeFalse();
    });

    it('matches a payment when its period overlaps the selected range', function () {
        $this->getJson('/api/v1/reports/salaries?period_from=2026-03-15&period_to=2026-03-20')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.period_start', '2026-03-01')
            ->assertJsonPath('data.0.payable_amount', '100.0000');
    });

    it('filters paid on without using the salary period', function () {
        $this->getJson('/api/v1/reports/salaries?paid_from=2026-04-01&paid_to=2026-04-30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.paid_on', '2026-04-05')
            ->assertJsonPath('data.0.payable_amount', '50.0000');
    });

    it('filters by staff, cycle, year, month, and week', function () {
        $this->getJson('/api/v1/reports/salaries?user_id='.$this->mina->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/reports/salaries?cycle=weekly')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.staff_name', 'Rafi Ahmed');

        $this->getJson('/api/v1/reports/salaries?year=2026&month=4')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.period_month', 4);

        $this->getJson('/api/v1/reports/salaries?week=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.period_week', 2);
    });

    it('returns 422 when the cycle or the period range is invalid', function () {
        $this->getJson('/api/v1/reports/salaries?cycle=posted')
            ->assertUnprocessable()
            ->assertJsonPath('errors.cycle.0', 'The selected cycle is invalid.');

        $this->getJson('/api/v1/reports/salaries?period_from=2026-04-10&period_to=2026-04-01')
            ->assertUnprocessable()
            ->assertJsonPath('errors.period_to.0', 'The period end must be on or after the period start.');
    });

    it('downloads the payments and the payable total as a pdf', function () {
        SnappyPdf::fake();

        $this->get('/api/v1/reports/salaries/export/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        SnappyPdf::assertViewIs('hr::reports.salaries');
        SnappyPdf::assertSeeText('Mina Chowdhury');
        SnappyPdf::assertSeeText('Kitchen');
        SnappyPdf::assertSeeText('175.00');
        SnappyPdf::assertDontSeeText('500.00');
    });

    it('downloads the filtered rows as excel', function () {
        Excel::fake();
        $this->travelTo('2026-04-06 09:15:00');

        $this->get('/api/v1/reports/salaries/export/excel?cycle=weekly')
            ->assertOk();

        Excel::assertDownloaded('salary-report-2026-04-06-091500.xlsx', function (SalaryReportExcelExport $export): bool {
            $flat = collect($export->array())->flatten();

            return $flat->contains('Rafi Ahmed')
                && $flat->contains(25.0)
                && ! $flat->contains('Mina Chowdhury');
        });
    });
});
