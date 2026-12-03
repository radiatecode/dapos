<?php

use App\Enums\Permission;
use App\Models\User;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchasePayment;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;
use DA\Inventory\Supports\Reports\RawPurchaseReportExcelExport;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;

function allowRawPurchaseReport(User $user): User
{
    $user->unsetRelation('tenant');
    $subscription = $user->tenant->subscription;
    $features = collect($subscription->features ?? [])
        ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
        ->push(Features::RAW_PURCHASE_REPORT->value)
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
        '/api/v1/reports/raw-purchases',
        '/api/v1/reports/raw-purchases/summary',
        '/api/v1/reports/raw-purchases/export/pdf',
        '/api/v1/reports/raw-purchases/export/excel',
    ]);

    it('returns 403 when the user cannot view raw purchase reports', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesView]);

        $this->getJson('/api/v1/reports/raw-purchases')->assertForbidden();
    });

    it('returns 403 when the subscription does not include the raw purchase report', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesReportsView]);

        $this->getJson('/api/v1/reports/raw-purchases')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });
});

describe('with recorded raw purchases', function () {
    beforeEach(function () {
        $this->user = allowRawPurchaseReport(actingAsTenantUser(permissions: [Permission::RawPurchasesReportsView]));
        $tenantId = (int) $this->user->tenant_id;

        $this->store = Store::factory()->create(['tenant_id' => $tenantId, 'name' => 'Main']);
        $this->supplier = Supplier::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Acme Supplies',
        ]);

        $paid = RawPurchase::factory()->create([
            'tenant_id' => $tenantId,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'invoice_no' => 'RM-PAID',
            'purchase_date' => '2026-10-20',
            'grand_total' => '100.0000',
            'payment_status' => RawPurchasePaymentStatus::Paid,
        ]);
        RawPurchasePayment::factory()->create([
            'tenant_id' => $tenantId,
            'raw_purchases_id' => $paid->id,
            'amount' => '100.0000',
            'recorded_by' => $this->user->id,
        ]);
        RawPurchase::factory()->create([
            'tenant_id' => $tenantId,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'invoice_no' => 'RM-DUE',
            'purchase_date' => '2026-10-05',
            'grand_total' => '40.0000',
            'payment_status' => RawPurchasePaymentStatus::Unpaid,
        ]);

        Model::withoutEvents(function (): void {
            $otherTenant = Tenant::factory()->create();

            RawPurchase::factory()->create([
                'tenant_id' => $otherTenant->id,
                'invoice_no' => 'RM-FOREIGN',
                'grand_total' => '500.0000',
                'payment_status' => RawPurchasePaymentStatus::Paid,
            ]);
        });
    });

    it('lists matching raw purchases and keeps payment totals when a payment filter is applied', function () {
        $this->getJson('/api/v1/reports/raw-purchases?payment_status=Paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-PAID')
            ->assertJsonPath('data.0.payment_status', 'Paid')
            ->assertJsonPath('data.0.paid_amount', '100.0000')
            ->assertJsonPath('data.0.due_amount', '0.0000')
            ->assertJsonPath('data.0.supplier.name', 'Acme Supplies')
            ->assertJsonPath('data.0.store.name', 'Main')
            ->assertJsonMissing(['invoice_no' => 'RM-FOREIGN']);

        $this->getJson('/api/v1/reports/raw-purchases/summary?payment_status=Paid')
            ->assertOk()
            ->assertJsonPath('data.total_purchases', 2)
            ->assertJsonPath('data.total_amount', '140.0000')
            ->assertJsonPath('data.total_paid', '100.0000')
            ->assertJsonPath('data.total_due', '40.0000')
            ->assertJsonPath('data.paid_count', 1)
            ->assertJsonPath('data.unpaid_count', 1)
            ->assertJsonPath('data.partial_count', 0);
    });

    it('returns 422 when the payment filter is invalid', function () {
        $this->getJson('/api/v1/reports/raw-purchases?payment_status=Later')
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment_status.0', 'The selected payment status is invalid.');
    });

    it('excludes raw purchases in stores the user is not allocated to', function () {
        $blocked = Store::factory()->create(['tenant_id' => $this->user->tenant_id, 'name' => 'Blocked']);
        RawPurchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'supplier_id' => $this->supplier->id,
            'store_id' => $blocked->id,
            'invoice_no' => 'RM-HIDDEN',
            'grand_total' => '90.0000',
        ]);
        $cashier = User::factory()->forTenant($this->user->tenant)->withPermissions([
            Permission::RawPurchasesReportsView,
        ])->create();
        $cashier->stores()->attach($this->store->id, ['tenant_id' => $this->user->tenant_id]);
        Sanctum::actingAs(allowRawPurchaseReport($cashier));

        $this->getJson('/api/v1/reports/raw-purchases')
            ->assertOk()
            ->assertJsonMissing(['invoice_no' => 'RM-HIDDEN']);

        $this->getJson('/api/v1/reports/raw-purchases/summary')
            ->assertOk()
            ->assertJsonPath('data.total_purchases', 2)
            ->assertJsonPath('data.total_amount', '140.0000');
    });

    it('downloads the raw purchases and the summary as a pdf', function () {
        SnappyPdf::fake();

        $this->get('/api/v1/reports/raw-purchases/export/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        SnappyPdf::assertViewIs('inventory::reports.raw-purchases');
        SnappyPdf::assertSeeText('RM-PAID');
        SnappyPdf::assertSeeText('RM-DUE');
        SnappyPdf::assertSeeText('140.00');
        SnappyPdf::assertSeeText('100.00');
        SnappyPdf::assertSeeText('71.4% collected');
        SnappyPdf::assertSeeText('1 raw purchase outstanding');
        SnappyPdf::assertDontSeeText('RM-FOREIGN');
    });

    it('downloads the filtered rows and the unfiltered payment totals as excel', function () {
        Excel::fake();
        $this->travelTo('2026-10-30 17:50:00');

        $this->get('/api/v1/reports/raw-purchases/export/excel?payment_status=Unpaid')
            ->assertOk();

        Excel::assertDownloaded('raw-purchase-report-2026-10-30-175000.xlsx', function (RawPurchaseReportExcelExport $export): bool {
            $sheet = $export->array();
            $rows = collect($sheet)->filter(fn (array $row): bool => in_array($row[1] ?? null, ['RM-PAID', 'RM-DUE'], true));

            return $rows->count() === 1
                && $rows->first()[1] === 'RM-DUE'
                && $rows->first()[3] === 'Acme Supplies'
                && $rows->first()[9] === 'Unpaid'
                && in_array(['Total purchases', 2], $sheet, true)
                && in_array(['Total purchase amount', 140.0], $sheet, true)
                && in_array(['Total paid', 100.0], $sheet, true)
                && in_array(['Total due', 40.0], $sheet, true)
                && in_array(['Collected', '71.4%'], $sheet, true)
                && in_array(['Purchases outstanding', 1], $sheet, true)
                && in_array(['Payment', 'Unpaid'], $sheet, true)
                && end($sheet)[0] === 'Total'
                && end($sheet)[5] === 40.0;
        });
    });
});
