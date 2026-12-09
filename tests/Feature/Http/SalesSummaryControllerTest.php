<?php

use App\Enums\Permission;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\PaymentMethod;
use DA\Inventory\Models\Payment;
use DA\Inventory\Models\ProductVariant;
use DA\Inventory\Models\Sale;
use DA\Inventory\Models\SaleItem;
use Illuminate\Database\Eloquent\Model;

function summarySale(
    ProductVariant $variant,
    string $saleDate,
    string $grandTotal,
    string $tax,
    string $paid,
    string $cogs,
    string $quantity = '1.0000',
): Sale {
    $sale = Sale::factory()->create([
        'tenant_id' => $variant->tenant_id,
        'sale_date' => $saleDate,
        'subtotal' => $grandTotal,
        'tax_amount' => $tax,
        'grand_total' => $grandTotal,
        'paid_amount' => $paid,
        'due_amount' => bcsub($grandTotal, $paid, 4),
    ]);

    SaleItem::factory()->create([
        'tenant_id' => $variant->tenant_id,
        'sale_id' => $sale->id,
        'product_variant_id' => $variant->id,
        'product_id' => $variant->product_id,
        'quantity' => $quantity,
        'tax_amount' => $tax,
        'subtotal' => $grandTotal,
        'total' => $grandTotal,
        'cogs' => $cogs,
    ]);

    return $sale;
}

function summaryPayment(Sale $sale, PaymentMethod $method, string $paid): void
{
    Payment::factory()->create([
        'sale_id' => $sale->id,
        'payment_method' => $method->value,
        'bill_amount' => $sale->grand_total,
        'received_amount' => $paid,
        'paid_amount' => $paid,
        'due_amount' => bcsub((string) $sale->grand_total, $paid, 4),
    ]);
}

beforeEach(function () {
    $this->travelTo('2026-10-15 10:00:00');
});

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function () {
        $this->getJson('/api/v1/reports/sales-summary')->assertUnauthorized();
    });

    it('returns 403 when the user cannot view sales reports', function () {
        actingAsTenantUser(permissions: [Permission::DashboardView]);

        $this->getJson('/api/v1/reports/sales-summary')->assertForbidden();
    });
});

describe('a chosen month', function () {
    beforeEach(function () {
        $user = actingAsTenantUser(permissions: [Permission::SalesReportsView]);
        $tenantId = (int) $user->tenant_id;

        $tea = ProductVariant::factory()->create(['tenant_id' => $tenantId, 'name' => null]);
        $coffee = ProductVariant::factory()->create(['tenant_id' => $tenantId, 'name' => null]);
        $tea->product->update(['name' => 'Red Label Tea']);
        $coffee->product->update(['name' => 'Nescafe Sunrise']);
        $tea->product->category->update(['name' => 'Groceries']);
        $coffee->product->category->update(['name' => 'Beverages']);

        $octoberTea = summarySale($tea, '2026-10-03', '200', '20', '200', '80', '2.0000');
        $octoberCoffee = summarySale($coffee, '2026-10-15', '100', '10', '60', '40');
        $monthEndTea = summarySale($tea, '2026-10-31', '10', '0', '10', '4');
        $september = summarySale($tea, '2026-09-10', '150', '0', '150', '100');
        summarySale($coffee, '2026-11-01', '999', '0', '999', '10');

        summaryPayment($octoberTea, PaymentMethod::CASH, '200');
        summaryPayment($octoberCoffee, PaymentMethod::CARD, '60');
        summaryPayment($monthEndTea, PaymentMethod::CASH, '10');
        summaryPayment($september, PaymentMethod::CASH, '150');

        Model::withoutEvents(function (): void {
            $otherTenant = Tenant::factory()->create();
            $otherVariant = ProductVariant::factory()->create(['tenant_id' => $otherTenant->id]);
            $otherSale = summarySale($otherVariant, '2026-10-15', '5000', '0', '5000', '1000');
            summaryPayment($otherSale, PaymentMethod::CASH, '5000');
        });
    });

    it('summarizes the current month and leaves out other months and tenants', function () {
        $this->getJson('/api/v1/reports/sales-summary')
            ->assertOk()
            ->assertExactJson(['data' => [
                'month' => '2026-10',
                'label' => 'Oct 2026',
                'revenue' => '310.0000',
                'average_order' => '103.3333',
                'tax_amount' => '30.0000',
                'net_profit' => '156.0000',
                'invoice_count' => 3,
                'margin' => '50.3225',
                'change' => [
                    'change_amount' => '160.0000',
                    'change_percentage' => '106.6666',
                    'trend' => 'up',
                ],
                'weeks' => [
                    ['label' => 'Wk 1', 'amount' => '200.0000'],
                    ['label' => 'Wk 2', 'amount' => '0.0000'],
                    ['label' => 'Wk 3', 'amount' => '100.0000'],
                    ['label' => 'Wk 4', 'amount' => '0.0000'],
                    ['label' => 'Wk 5', 'amount' => '10.0000'],
                ],
                'payments' => [
                    ['method' => 'Cash', 'amount' => '210.0000', 'share' => '77.7777'],
                    ['method' => 'Card', 'amount' => '60.0000', 'share' => '22.2222'],
                ],
                'categories' => [
                    ['name' => 'Groceries', 'amount' => '210.0000', 'share' => '67.7419'],
                    ['name' => 'Beverages', 'amount' => '100.0000', 'share' => '32.2580'],
                ],
                'top_products' => [
                    [
                        'rank' => 1,
                        'name' => 'Red Label Tea',
                        'variant_name' => null,
                        'quantity' => '3.0000',
                        'amount' => '210.0000',
                    ],
                    [
                        'rank' => 2,
                        'name' => 'Nescafe Sunrise',
                        'variant_name' => null,
                        'quantity' => '1.0000',
                        'amount' => '100.0000',
                    ],
                ],
            ]]);
    });

    it('uses the requested month when the previous month had no earlier sales', function () {
        $this->getJson('/api/v1/reports/sales-summary?month=2026-09')
            ->assertOk()
            ->assertJsonPath('data.month', '2026-09')
            ->assertJsonPath('data.revenue', '150.0000')
            ->assertJsonPath('data.invoice_count', 1)
            ->assertJsonPath('data.change.change_percentage', null)
            ->assertJsonPath('data.weeks.1.amount', '150.0000')
            ->assertJsonPath('data.payments.0.amount', '150.0000');
    });
});

describe('month validation', function () {
    beforeEach(function () {
        actingAsTenantUser(permissions: [Permission::SalesReportsView]);
    });

    it('rejects a month that is not a calendar month', function () {
        $this->getJson('/api/v1/reports/sales-summary?month=2026-13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => 'Choose a valid month.']);
    });

    it('rejects a month that has not started', function () {
        $this->getJson('/api/v1/reports/sales-summary?month=2026-11')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => 'Choose a month that has started.']);
    });
});
