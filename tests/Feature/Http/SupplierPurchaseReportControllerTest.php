<?php

use App\Enums\Permission;
use App\Models\User;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\PurchasePaymentStatus;
use DA\Inventory\Models\Purchase;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;
use DA\Inventory\Supports\Reports\SupplierPurchaseReportExcelExport;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;

function allowSupplierPurchaseReport(User $user): User
{
    $user->unsetRelation('tenant');
    $subscription = $user->tenant->subscription;
    $features = collect($subscription->features ?? [])
        ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
        ->push(Features::SUPPLIER_PURCHASE_REPORT->value)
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
        '/api/v1/reports/supplier-purchases',
        '/api/v1/reports/supplier-purchases/summary',
        '/api/v1/reports/supplier-purchases/export/pdf',
        '/api/v1/reports/supplier-purchases/export/excel',
    ]);

    it('returns 403 when the user cannot view supplier purchase reports', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingView]);

        $this->getJson('/api/v1/reports/supplier-purchases')->assertForbidden();
    });

    it('returns 403 when the subscription does not include the supplier purchase report', function () {
        actingAsTenantUser(permissions: [Permission::SupplierPurchasesReportsView]);

        $this->getJson('/api/v1/reports/supplier-purchases')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });
});

describe('with recorded purchases', function () {
    beforeEach(function () {
        $this->user = allowSupplierPurchaseReport(actingAsTenantUser(permissions: [Permission::SupplierPurchasesReportsView]));
        $tenantId = (int) $this->user->tenant_id;

        $this->store = Store::factory()->create(['tenant_id' => $tenantId, 'name' => 'Main']);
        $this->supplier = Supplier::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Acme Supplies',
        ]);

        Purchase::factory()->create([
            'tenant_id' => $tenantId,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO-PAID',
            'order_date' => '2026-10-20',
            'grand_total' => '100.0000',
            'paid_amount' => '100.0000',
            'due_amount' => '0.0000',
            'payment_status' => PurchasePaymentStatus::Paid,
        ]);
        Purchase::factory()->create([
            'tenant_id' => $tenantId,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO-DUE',
            'order_date' => '2026-10-05',
            'grand_total' => '40.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '40.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);
        RawPurchase::factory()->create([
            'tenant_id' => $tenantId,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'invoice_no' => 'RM-OTHER',
            'purchase_date' => '2026-10-18',
            'grand_total' => '80.0000',
        ]);

        Model::withoutEvents(function (): void {
            $otherTenant = Tenant::factory()->create();

            Purchase::factory()->create([
                'tenant_id' => $otherTenant->id,
                'po_number' => 'PO-FOREIGN',
                'grand_total' => '500.0000',
                'paid_amount' => '500.0000',
                'due_amount' => '0.0000',
                'payment_status' => PurchasePaymentStatus::Paid,
            ]);
        });
    });

    it('lists purchase invoices only, with number, date, total, paid, and due', function () {
        $this->getJson('/api/v1/reports/supplier-purchases')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', [
                'invoice_no' => 'PO-PAID',
                'date' => '2026-10-20',
                'total_payment' => '100.0000',
                'paid' => '100.0000',
                'due' => '0.0000',
            ])
            ->assertJsonPath('data.1', [
                'invoice_no' => 'PO-DUE',
                'date' => '2026-10-05',
                'total_payment' => '40.0000',
                'paid' => '0.0000',
                'due' => '40.0000',
            ])
            ->assertJsonMissing(['invoice_no' => 'RM-OTHER'])
            ->assertJsonMissing(['invoice_no' => 'PO-FOREIGN']);

        $this->getJson('/api/v1/reports/supplier-purchases/summary')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'total_payment' => '140.0000',
                    'total_paid' => '100.0000',
                    'total_due' => '40.0000',
                ],
            ]);
    });

    it('keeps the overall totals when a payment filter limits the invoice list', function () {
        $this->getJson('/api/v1/reports/supplier-purchases?payment_status=Paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'PO-PAID');

        $this->getJson('/api/v1/reports/supplier-purchases/summary?payment_status=Paid')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'total_payment' => '140.0000',
                    'total_paid' => '100.0000',
                    'total_due' => '40.0000',
                ],
            ]);
    });

    it('returns 422 when the payment filter is invalid', function () {
        $this->getJson('/api/v1/reports/supplier-purchases?payment_status=Later')
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment_status.0', 'The selected payment status is invalid.');
    });

    it('returns 422 when the end date is before the start date', function () {
        $this->getJson('/api/v1/reports/supplier-purchases?date_from=2026-10-20&date_to=2026-10-01')
            ->assertUnprocessable()
            ->assertJsonPath('errors.date_to.0', 'The end date must be on or after the start date.');
    });

    it('limits the list and the totals to the selected supplier and dates', function () {
        $otherSupplier = Supplier::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'name' => 'Other Supplies',
        ]);
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'store_id' => $this->store->id,
            'supplier_id' => $otherSupplier->id,
            'po_number' => 'PO-OTHER',
            'order_date' => '2026-10-20',
            'grand_total' => '25.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '25.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO-OLD',
            'order_date' => '2026-01-01',
            'grand_total' => '10.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '10.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);

        $query = http_build_query([
            'supplier_id' => $this->supplier->id,
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
        ]);

        $this->getJson('/api/v1/reports/supplier-purchases?'.$query)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['invoice_no' => 'PO-OTHER'])
            ->assertJsonMissing(['invoice_no' => 'PO-OLD']);

        $this->getJson('/api/v1/reports/supplier-purchases/summary?'.$query)
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'total_payment' => '140.0000',
                    'total_paid' => '100.0000',
                    'total_due' => '40.0000',
                ],
            ]);
    });

    it('treats wildcard characters in the search literally', function () {
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO-50%OFF',
            'order_date' => '2026-10-12',
            'grand_total' => '15.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '15.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO-5000',
            'order_date' => '2026-10-12',
            'grand_total' => '15.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '15.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);

        $this->getJson('/api/v1/reports/supplier-purchases?search=50%25')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'PO-50%OFF');
    });

    it('excludes purchases in stores the user is not allocated to', function () {
        $blocked = Store::factory()->create(['tenant_id' => $this->user->tenant_id, 'name' => 'Blocked']);
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'supplier_id' => $this->supplier->id,
            'store_id' => $blocked->id,
            'po_number' => 'PO-HIDDEN',
            'grand_total' => '90.0000',
        ]);
        $cashier = User::factory()->forTenant($this->user->tenant)->withPermissions([
            Permission::SupplierPurchasesReportsView,
        ])->create();
        $cashier->stores()->attach($this->store->id, ['tenant_id' => $this->user->tenant_id]);
        Sanctum::actingAs(allowSupplierPurchaseReport($cashier));

        $this->getJson('/api/v1/reports/supplier-purchases')
            ->assertOk()
            ->assertJsonMissing(['invoice_no' => 'PO-HIDDEN']);

        $this->getJson('/api/v1/reports/supplier-purchases/summary')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'total_payment' => '140.0000',
                    'total_paid' => '100.0000',
                    'total_due' => '40.0000',
                ],
            ]);
    });

    it('downloads the purchases and the overall totals as a pdf', function () {
        SnappyPdf::fake();

        $this->get('/api/v1/reports/supplier-purchases/export/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        SnappyPdf::assertViewIs('inventory::reports.supplier-purchases');
        SnappyPdf::assertSeeText('PO-PAID');
        SnappyPdf::assertSeeText('PO-DUE');
        SnappyPdf::assertSeeText('140.00');
        SnappyPdf::assertSeeText('100.00');
        SnappyPdf::assertSeeText('40.00');
        SnappyPdf::assertDontSeeText('PO-FOREIGN');
        SnappyPdf::assertDontSeeText('RM-OTHER');
        SnappyPdf::assertDontSeeText('Unpaid');
    });

    it('escapes invoice numbers in the pdf', function () {
        Purchase::factory()->create([
            'tenant_id' => $this->user->tenant_id,
            'store_id' => $this->store->id,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'PO<script>',
            'order_date' => '2026-10-21',
            'grand_total' => '5.0000',
            'paid_amount' => '0.0000',
            'due_amount' => '5.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);

        SnappyPdf::fake();

        $this->get('/api/v1/reports/supplier-purchases/export/pdf')->assertOk();

        SnappyPdf::assertDontSee('<script>');
        SnappyPdf::assertSee('&lt;script&gt;');
    });

    it('downloads the filtered purchases and the overall totals as excel', function () {
        Excel::fake();
        $this->travelTo('2026-10-30 17:50:00');

        $this->get('/api/v1/reports/supplier-purchases/export/excel?payment_status=Unpaid')
            ->assertOk();

        Excel::assertDownloaded('supplier-purchase-report-2026-10-30-175000.xlsx', function (SupplierPurchaseReportExcelExport $export): bool {
            $sheet = $export->array();
            $rows = collect($sheet)->filter(fn (array $row): bool => in_array($row[0] ?? null, ['PO-PAID', 'PO-DUE', 'RM-OTHER'], true));

            return $rows->count() === 1
                && $rows->first()[0] === 'PO-DUE'
                && $rows->first()[2] === 40.0
                && $rows->first()[3] === 0.0
                && $rows->first()[4] === 40.0
                && in_array(['Total payment', 140.0], $sheet, true)
                && in_array(['Total paid', 100.0], $sheet, true)
                && in_array(['Total due', 40.0], $sheet, true)
                && end($sheet)[0] === 'Total'
                && end($sheet)[2] === 40.0;
        });
    });
});
