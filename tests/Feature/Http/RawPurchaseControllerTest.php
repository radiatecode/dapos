<?php

use App\Enums\Permission;
use App\Models\User;
use App\Services\AllocatedStores;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Currency;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Models\Item;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchaseItem;
use DA\Inventory\Models\RawPurchasePayment;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rawPurchasePayload(array $overrides = []): array
{
    return array_replace([
        'supplier_id' => 1,
        'store_id' => 1,
        'purchase_date' => '2026-11-30',
        'currency' => 'BDT',
        'discount_amount' => '2',
        'tax_percent' => '0',
        'remarks' => 'Weekly flour order',
        'items' => [[
            'item_id' => 1,
            'quantity' => '2',
            'unit_cost' => '10',
            'discount_amount' => '1',
            'tax_amount' => '0.5000',
        ]],
    ], $overrides);
}

/**
 * @return array{supplier_id: int, store_id: int, item_id: int}
 */
function rawPurchaseCatalog(int $tenantId): array
{
    Currency::query()->firstOrCreate(
        ['code' => 'BDT'],
        ['name' => 'Bangladeshi Taka', 'symbol' => 'Tk', 'is_active' => true],
    );

    return [
        'supplier_id' => Supplier::factory()->create(['tenant_id' => $tenantId])->id,
        'store_id' => Store::factory()->create(['tenant_id' => $tenantId])->id,
        'item_id' => Item::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Wheat Flour',
        ])->id,
    ];
}

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function (string $method, string $uri) {
        $this->json($method, $uri, rawPurchasePayload())->assertUnauthorized();
    })->with([
        ['GET', '/api/v1/raw-purchases'],
        ['GET', '/api/v1/raw-purchases/summary'],
        ['POST', '/api/v1/raw-purchases'],
        ['GET', '/api/v1/raw-purchases/1'],
        ['PUT', '/api/v1/raw-purchases/1'],
        ['PUT', '/api/v1/raw-purchases/1/status'],
        ['POST', '/api/v1/raw-purchases/1/payments'],
        ['POST', '/api/v1/raw-purchases/delete'],
    ]);

    it('returns 403 when the user lacks the required permission', function () {
        actingAsTenantUser(permissions: [Permission::ItemsView]);

        $this->getJson('/api/v1/raw-purchases')->assertForbidden();
        $this->getJson('/api/v1/raw-purchases/summary')->assertForbidden();
        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload())->assertForbidden();
        $this->postJson('/api/v1/raw-purchases/1/payments', ['amount' => '1'])->assertForbidden();
    });

    it('returns 403 when marking a raw purchase received without update permission', function () {
        $user = actingAsTenantUser(permissions: [Permission::RawPurchasesView]);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $user->tenant_id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id.'/status', [
            'status' => 'Received',
        ])->assertForbidden();
    });

    it('returns 403 when the subscription does not include raw material purchases', function () {
        $user = actingAsTenantUser(permissions: [Permission::RawPurchasesView]);
        $subscription = $user->tenant->subscription;
        $subscription->features = collect($subscription->features ?? [])
            ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
            ->reject(fn (string $feature): bool => $feature === Features::RAW_PURCHASES->value)
            ->values()
            ->all();
        $subscription->save();
        $user->unsetRelation('tenant');

        $this->getJson('/api/v1/raw-purchases')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });
});

describe('index and show', function () {
    it('lists raw purchases for the current tenant newest first', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $older = RawPurchase::factory()->create(['tenant_id' => $tenant->id, 'invoice_no' => 'RM-OLDER']);
        $newer = RawPurchase::factory()->received()->create(['tenant_id' => $tenant->id, 'invoice_no' => 'RM-NEWER']);
        RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create(['invoice_no' => 'RM-FOREIGN']));

        $this->getJson('/api/v1/raw-purchases')
            ->assertOk()
            ->assertJsonPath('data.0.invoice_no', 'RM-NEWER')
            ->assertJsonPath('data.0.status', 'Received')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonMissing(['invoice_no' => 'RM-FOREIGN']);
    });

    it('filters raw purchases by status, payment status, supplier, and date', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $supplier = Supplier::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Acme Mills']);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'invoice_no' => 'RM-PENDING',
            'purchase_date' => '2026-11-01',
            'payment_status' => RawPurchasePaymentStatus::Unpaid,
        ]);
        RawPurchase::factory()->received()->paid()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-RECEIVED',
            'purchase_date' => '2026-12-01',
        ]);

        $this->getJson('/api/v1/raw-purchases?status=Pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-PENDING');

        $this->getJson('/api/v1/raw-purchases?payment_status=Paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-RECEIVED');

        $this->getJson('/api/v1/raw-purchases?supplier_id='.$supplier->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-PENDING');

        $this->getJson('/api/v1/raw-purchases?date_from=2026-11-01&date_to=2026-11-30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-PENDING');
    });

    it('searches raw purchases by invoice number and supplier name', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $supplier = Supplier::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Acme Mills']);
        $otherSupplier = Supplier::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Other Mills']);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'invoice_no' => 'RM-ACME',
        ]);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $otherSupplier->id,
            'invoice_no' => 'RM-OTHER',
        ]);

        $this->getJson('/api/v1/raw-purchases?search=RM-ACME')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-ACME');

        $this->getJson('/api/v1/raw-purchases?search=Acme')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_no', 'RM-ACME');
    });

    it('treats wildcard characters in the search literally', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $discounted = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-50%OFF',
        ]);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-5000',
        ]);

        $this->getJson('/api/v1/raw-purchases?search=50%25')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $discounted->id);
    });

    it('accepts a limit page size and ignores blank filters', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        RawPurchase::factory()->count(2)->create(['tenant_id' => $tenant->id]);

        $this->getJson('/api/v1/raw-purchases?limit=1&status=&payment_status=&search=&supplier_id=&date_from=&date_to=')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);
    });

    it('returns 422 when the end date is before the start date', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesView]);

        $this->getJson('/api/v1/raw-purchases?date_from=2026-11-30&date_to=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    });

    it('summarizes raw purchases for the current tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'grand_total' => '10.0000',
            'payment_status' => RawPurchasePaymentStatus::Unpaid,
        ]);
        RawPurchase::factory()->received()->create([
            'tenant_id' => $tenant->id,
            'grand_total' => '25.5000',
            'payment_status' => RawPurchasePaymentStatus::Paid,
        ]);
        RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create(['grand_total' => '99.0000']));

        $this->getJson('/api/v1/raw-purchases/summary')
            ->assertOk()
            ->assertJsonPath('data.total_purchases', 2)
            ->assertJsonPath('data.total_amount', '35.5000')
            ->assertJsonPath('data.received_count', 1)
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonPath('data.ordered_count', 0)
            ->assertJsonPath('data.paid_count', 1)
            ->assertJsonPath('data.unpaid_count', 1)
            ->assertJsonPath('data.partial_count', 0);
    });

    it('returns the raw purchase with its material lines', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $item = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Wheat Flour']);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-SHOW',
            'currency' => 'BDT',
        ]);
        RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'item_id' => $item->id,
            'quantity' => '2.0000',
            'unit_cost' => '10.0000',
            'total' => '20.0000',
        ]);

        $this->getJson('/api/v1/raw-purchases/'.$purchase->id)
            ->assertOk()
            ->assertJsonPath('data.invoice_no', 'RM-SHOW')
            ->assertJsonPath('data.currency', 'BDT')
            ->assertJsonPath('data.items.0.item_id', $item->id)
            ->assertJsonPath('data.items.0.item.name', 'Wheat Flour')
            ->assertJsonPath('data.items.0.quantity', '2.0000')
            ->assertJsonCount(0, 'data.payments');
    });

    it('returns 404 when tenant A requests a tenant B raw purchase', function () {
        $tenantA = Tenant::factory()->create();
        actingAsTenantUser($tenantA, [Permission::RawPurchasesView]);
        $foreign = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create());

        $this->getJson('/api/v1/raw-purchases/'.$foreign->id)->assertNotFound();
    });

    it('hides raw purchases for stores the user is not allocated to', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesView]);
        $allowed = Store::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Allowed']);
        $blocked = Store::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Blocked']);
        $user->stores()->attach($allowed->id, ['tenant_id' => $tenant->id]);
        AllocatedStores::forget($user);
        $visible = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'store_id' => $allowed->id,
            'invoice_no' => 'RM-ALLOWED',
        ]));
        $hidden = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'store_id' => $blocked->id,
            'invoice_no' => 'RM-BLOCKED',
        ]));

        $this->getJson('/api/v1/raw-purchases')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonMissing(['invoice_no' => 'RM-BLOCKED']);

        $this->getJson('/api/v1/raw-purchases/'.$hidden->id)->assertNotFound();
    });
});

describe('store', function () {
    it('creates a raw purchase and calculates totals from the material lines', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        $sugar = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sugar']);

        $response = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-1001',
            'tenant_id' => 999999,
            'grand_total' => '1',
            'status' => 'Ordered',
            'tax_percent' => '10',
            'items' => [
                [
                    'item_id' => $catalog['item_id'],
                    'quantity' => '2',
                    'unit_cost' => '10',
                    'discount_amount' => '1',
                    'tax_amount' => '0.5',
                ],
                [
                    'item_id' => $sugar->id,
                    'quantity' => '1',
                    'unit_cost' => '5',
                    'discount_amount' => '0',
                    'tax_amount' => '0',
                ],
            ],
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.invoice_no', 'RM-1001')
            ->assertJsonPath('data.currency', 'BDT')
            ->assertJsonPath('data.subtotal', '25.0000')
            ->assertJsonPath('data.discount_amount', '2.0000')
            ->assertJsonPath('data.tax_percent', '10.0000')
            ->assertJsonPath('data.tax_amount', '2.2500')
            ->assertJsonPath('data.grand_total', '24.7500')
            ->assertJsonPath('data.status', 'Ordered')
            ->assertJsonPath('data.payment_status', 'Unpaid')
            ->assertJsonCount(0, 'data.payments')
            ->assertJsonPath('data.created_by', $user->id)
            ->assertJsonPath('data.items.0.total', '19.5000')
            ->assertJsonPath('data.items.1.total', '5.0000')
            ->assertJsonPath('data.items.0.item.name', 'Wheat Flour');

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $response->json('data.id'),
            'tenant_id' => $tenant->id,
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-1001',
            'purchase_date' => '2026-11-30',
            'currency' => 'BDT',
            'subtotal' => '25.0000',
            'grand_total' => '24.7500',
            'status' => 'Ordered',
            'payment_status' => 'Unpaid',
            'remarks' => 'Weekly flour order',
            'created_by' => $user->id,
        ]);
        $this->assertDatabaseHas('raw_purchase_items', [
            'purchase_order_id' => $response->json('data.id'),
            'item_id' => $catalog['item_id'],
            'quantity' => '2.0000',
            'unit_cost' => '10.0000',
            'discount_amount' => '1.0000',
            'tax_amount' => '0.5000',
            'total' => '19.5000',
        ]);
        $this->assertDatabaseCount('purchases', 0);
    });

    it('calculates the overall tax from a percentage and rejects a tax amount', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_amount' => '5',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '100',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.tax_amount.0', 'The tax amount is calculated from the tax percentage.');

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-TAX',
            'discount_amount' => '0',
            'tax_percent' => '101',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '100',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('tax_percent');
    });

    it('generates an invoice number when one is not sent', function () {
        $this->travelTo('2026-11-30 08:00:00');
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'item_id' => $catalog['item_id'],
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
            'discount_amount' => '0',
            'tax_percent' => '0',
        ]))->assertCreated()
            ->assertJsonPath('data.invoice_no', 'RM-20261130-0001')
            ->assertJsonPath('data.grand_total', '4.0000')
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.payment_status', 'Unpaid');
    });

    it('records the opening paid amount as a payment', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesCreate, Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $purchaseId = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-OPEN',
            'discount_amount' => '0',
            'tax_percent' => '0',
            'paid_amount' => '4',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()
            ->assertJsonPath('data.grand_total', '10.0000')
            ->assertJsonPath('data.payment_status', 'Partial')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', '4.0000')
            ->assertJsonPath('data.payments.0.balance_due', '6.0000')
            ->assertJsonPath('data.payments.0.reference_number', null)
            ->assertJsonPath('data.payments.0.note', null)
            ->assertJsonPath('data.payments.0.recorded_by', $user->id)
            ->json('data.id');

        $this->assertDatabaseHas('raw_purchase_payments', [
            'tenant_id' => $tenant->id,
            'raw_purchases_id' => $purchaseId,
            'amount' => '4.0000',
            'reference_number' => null,
            'note' => null,
            'recorded_by' => $user->id,
        ]);

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '6'])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'Paid')
            ->assertJsonCount(2, 'data.payments')
            ->assertJsonPath('data.payments.1.balance_due', '0.0000');
    });

    it('marks the raw purchase paid when the opening payment equals the grand total', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_percent' => '0',
            'paid_amount' => '10',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()
            ->assertJsonPath('data.payment_status', 'Paid')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', '10.0000')
            ->assertJsonPath('data.payments.0.balance_due', '0.0000');
    });

    it('returns 422 when the opening paid amount exceeds the grand total', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_percent' => '0',
            'paid_amount' => '11',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.paid_amount.0', 'The paid amount cannot exceed the grand total.');

        $this->assertDatabaseCount('raw_purchases', 0);
        $this->assertDatabaseCount('raw_purchase_payments', 0);
    });

    it('returns 422 when a raw purchase is saved for a store the user is not allocated to', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        $blocked = Store::factory()->create(['tenant_id' => $tenant->id]);
        $user->stores()->attach($catalog['store_id'], ['tenant_id' => $tenant->id]);
        AllocatedStores::forget($user);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $blocked->id,
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.store_id.0', 'The selected store is not allocated to you.');

        $this->assertDatabaseCount('raw_purchases', 0);
    });

    it('returns 422 when required fields are missing', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesCreate]);

        $this->postJson('/api/v1/raw-purchases', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.supplier_id.0', 'The supplier field is required.')
            ->assertJsonPath('errors.store_id.0', 'The store field is required.')
            ->assertJsonPath('errors.purchase_date.0', 'The purchase date field is required.')
            ->assertJsonPath('errors.currency.0', 'The currency field is required.')
            ->assertJsonPath('errors.items.0', 'At least one raw purchase item is required.');
    });

    it('returns 422 when the supplier, store, or item belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        rawPurchaseCatalog($tenant->id);
        $foreignSupplier = Supplier::factory()->create();
        $foreignStore = Store::factory()->create();
        $foreignItem = Item::factory()->create();

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $foreignSupplier->id,
            'store_id' => $foreignStore->id,
            'items' => [[
                'item_id' => $foreignItem->id,
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.supplier_id.0', 'The selected supplier is invalid.')
            ->assertJsonPath('errors.store_id.0', 'The selected store is invalid.')
            ->assertJsonPath('errors.items.0.item_id.0', 'The selected item is invalid.');
    });

    it('returns 422 when the currency is not an active catalog currency', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        Currency::factory()->create(['code' => 'USD', 'name' => 'US Dollar', 'is_active' => false]);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'currency' => 'usd',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.currency.0', 'The selected currency is invalid.');
    });

    it('returns 422 when the same material is added twice', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'items' => [
                ['item_id' => $catalog['item_id'], 'quantity' => '1', 'unit_cost' => '4'],
                ['item_id' => $catalog['item_id'], 'quantity' => '2', 'unit_cost' => '4'],
            ],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.items.1.item_id.0', 'This item is already added in the line.');
    });

    it('returns 422 when the line discount exceeds the line amount', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
                'discount_amount' => '5',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.items.0.discount_amount.0', 'The discount cannot exceed the line amount.');
    });

    it('returns 422 when the grand total would be negative', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '100',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.discount_amount.0', 'The grand total cannot be negative.');
    });

    it('returns 422 when the quantity is zero', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '0',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.items.0.quantity.0', 'The quantity must be greater than 0.');
    });

    it('returns 422 when a line id is sent on create', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'items' => [[
                'id' => 1,
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.items.0.id.0', 'A line id cannot be sent when creating a raw purchase.');
    });

    it('returns 422 when the invoice number is already used by the tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-TAKEN',
        ]);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-TAKEN',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.invoice_no.0', 'The invoice number has already been taken.');
    });

    it('returns 422 when the status is invalid', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'status' => 'Draft',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'The selected status is invalid.');
    });
});

describe('update and delete', function () {
    it('updates a received raw purchase and replaces its lines', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        $sugar = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sugar']);
        $purchase = RawPurchase::factory()->received()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-EDIT',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $kept = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'item_id' => $catalog['item_id'],
        ]);
        $removed = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'item_id' => $sugar->id,
        ]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-EDIT',
            'discount_amount' => '0',
            'tax_percent' => '0',
            'status' => 'Received',
            'items' => [[
                'id' => $kept->id,
                'item_id' => $catalog['item_id'],
                'quantity' => '3',
                'unit_cost' => '10',
            ]],
        ]))->assertOk()
            ->assertJsonPath('data.status', 'Received')
            ->assertJsonPath('data.subtotal', '30.0000')
            ->assertJsonPath('data.grand_total', '30.0000')
            ->assertJsonPath('data.items.0.id', $kept->id)
            ->assertJsonPath('data.items.0.total', '30.0000')
            ->assertJsonCount(1, 'data.items');

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchase->id,
            'grand_total' => '30.0000',
            'updated_by' => $user->id,
        ]);
        $this->assertModelMissing($removed);
    });

    it('returns 422 when a line from another raw purchase is sent', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-ONE',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $other = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'invoice_no' => 'RM-TWO',
        ]);
        $foreignLine = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $other->id,
        ]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-ONE',
            'items' => [[
                'id' => $foreignLine->id,
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.items.0.id.0', 'The selected line does not belong to this raw purchase.');
    });

    it('returns 422 when a non-creator updates a raw purchase', function () {
        $tenant = Tenant::factory()->create();
        $creator = User::factory()->forTenant($tenant)->create();
        $catalog = rawPurchaseCatalog($tenant->id);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-OWNED',
            'grand_total' => '10.0000',
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
        actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate, Permission::OnlyCreatorUpdate]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-OWNED',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '4',
                'unit_cost' => '10',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.raw_purchase.0', 'You are not authorized to update this raw purchase.');

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchase->id,
            'grand_total' => '10.0000',
        ]);
    });

    it('returns 404 when updating another tenant raw purchase', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);
        $foreign = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create());

        $this->putJson('/api/v1/raw-purchases/'.$foreign->id, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertNotFound();
    });

    it('marks a raw purchase received without changing finished-product stock', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'status' => 'Pending',
        ]);
        $line = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
        ]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id.'/status', [
            'status' => 'Received',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Received')
            ->assertJsonPath('data.items.0.id', $line->id);

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchase->id,
            'status' => 'Received',
            'updated_by' => $user->id,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
    });

    it('returns 422 when the status update is invalid', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->putJson('/api/v1/raw-purchases/'.$purchase->id.'/status', [
            'status' => 'Draft',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'The selected status is invalid.');
    });

    it('deletes a raw purchase and its lines', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesDelete]);
        $purchase = RawPurchase::factory()->create(['tenant_id' => $tenant->id]);
        $line = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
        ]);
        $payment = RawPurchasePayment::factory()->create([
            'raw_purchases_id' => $purchase->id,
            'amount' => '1.0000',
        ]);

        $this->postJson('/api/v1/raw-purchases/delete', [
            'action' => 'delete',
            'ids' => [$purchase->id],
        ])->assertOk()
            ->assertJsonPath('message', 'Raw purchase deleted successfully');

        $this->assertModelMissing($purchase);
        $this->assertModelMissing($line);
        $this->assertModelMissing($payment);
    });

    it('returns 404 when deleting another tenant raw purchase', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesDelete]);
        $foreign = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create());

        $this->postJson('/api/v1/raw-purchases/delete', [
            'action' => 'delete',
            'ids' => [$foreign->id],
        ])->assertNotFound();

        $this->assertModelExists($foreign);
    });

    it('returns 422 when a non-creator deletes a raw purchase', function () {
        $tenant = Tenant::factory()->create();
        $creator = User::factory()->forTenant($tenant)->create();
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
        actingAsTenantUser($tenant, [Permission::RawPurchasesDelete, Permission::OnlyCreatorDelete]);

        $this->postJson('/api/v1/raw-purchases/delete', [
            'action' => 'delete',
            'ids' => [$purchase->id],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.raw_purchase.0', 'You are not authorized to delete this raw purchase.');

        $this->assertModelExists($purchase);
    });

    it('rejects a delete request with an invalid action', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesDelete]);

        $this->postJson('/api/v1/raw-purchases/delete', [
            'action' => 'archive',
            'ids' => [1],
        ])->assertBadRequest();
    });

    it('returns 422 when deleting an item used on a raw purchase', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsDelete]);
        $purchase = RawPurchase::factory()->create(['tenant_id' => $tenant->id]);
        $line = RawPurchaseItem::factory()->create([
            'purchase_order_id' => $purchase->id,
        ]);

        $this->postJson('/api/v1/items/delete', [
            'action' => 'delete',
            'ids' => [$line->item_id],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.ids.0', 'This item cannot be deleted because it is used on a raw material purchase.');

        $this->assertModelExists(Item::query()->findOrFail($line->item_id));
    });
});

describe('payments', function () {
    it('records payments and includes them on the raw purchase', function () {
        $this->travelTo('2026-11-30 08:15:00');
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesCreate, Permission::RawPurchasesUpdate, Permission::RawPurchasesView]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $purchaseId = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()
            ->assertJsonPath('data.payment_status', 'Unpaid')
            ->assertJsonCount(0, 'data.payments')
            ->json('data.id');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', [
            'amount' => '4',
            'reference_number' => ' TRX-4 ',
            'note' => 'First installment',
            'tenant_id' => 999999,
            'raw_purchases_id' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.payment_status', 'Partial')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', '4.0000')
            ->assertJsonPath('data.payments.0.balance_due', '6.0000')
            ->assertJsonPath('data.payments.0.reference_number', 'TRX-4')
            ->assertJsonPath('data.payments.0.note', 'First installment')
            ->assertJsonPath('data.payments.0.recorded_by', $user->id)
            ->assertJsonPath('data.payments.0.recorder.name', $user->name)
            ->assertJsonPath('data.payments.0.paid_at', '2026-11-30T08:15:00.000000Z');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', [
            'amount' => '6',
            'paid_at' => '2026-12-01',
            'reference_number' => 'TRX-6',
            'note' => 'Final installment',
        ])->assertCreated()
            ->assertJsonPath('data.payment_status', 'Paid')
            ->assertJsonCount(2, 'data.payments')
            ->assertJsonPath('data.payments.1.amount', '6.0000')
            ->assertJsonPath('data.payments.1.balance_due', '0.0000')
            ->assertJsonPath('data.payments.1.paid_at', '2026-12-01T08:15:00.000000Z');

        $this->getJson('/api/v1/raw-purchases/'.$purchaseId)
            ->assertOk()
            ->assertJsonCount(2, 'data.payments')
            ->assertJsonPath('data.payment_status', 'Paid');

        $this->getJson('/api/v1/raw-purchases')
            ->assertOk()
            ->assertJsonPath('data.0.payment_status', 'Paid')
            ->assertJsonCount(2, 'data.0.payments');

        $this->assertDatabaseHas('raw_purchase_payments', [
            'tenant_id' => $tenant->id,
            'raw_purchases_id' => $purchaseId,
            'amount' => '4.0000',
            'reference_number' => 'TRX-4',
            'note' => 'First installment',
            'recorded_by' => $user->id,
            'paid_at' => '2026-11-30 08:15:00',
        ]);
        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchaseId,
            'payment_status' => 'Paid',
        ]);
    });

    it('returns 422 when the payment amount exceeds the balance due', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate, Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $purchaseId = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '4'])
            ->assertCreated();

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '7'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'The amount cannot exceed the balance due.');

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchaseId,
            'payment_status' => 'Partial',
        ]);
        $this->assertDatabaseCount('raw_purchase_payments', 1);
    });

    it('returns 422 when the raw purchase is already paid', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate, Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $purchaseId = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'discount_amount' => '0',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '10'])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'Paid');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'This raw purchase has no balance due.');
    });

    it('returns 422 when the payment amount is missing or zero', function (array $payload, string $message) {
        actingAsTenantUser(permissions: [Permission::RawPurchasesUpdate]);

        $this->postJson('/api/v1/raw-purchases/1/payments', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', $message);
    })->with([
        'missing amount' => [[], 'The amount field is required.'],
        'zero amount' => [['amount' => '0'], 'The amount must be greater than zero.'],
    ]);

    it('returns 422 when a raw purchase sends its own payment status', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::RawPurchasesCreate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'payment_status' => 'Paid',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.payment_status.0', 'The payment status is calculated from payments.');
    });

    it('returns 422 when an update drops the total below the amount already paid', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesCreate, Permission::RawPurchasesUpdate]);
        $catalog = rawPurchaseCatalog($tenant->id);

        $purchaseId = $this->postJson('/api/v1/raw-purchases', rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-PAID',
            'discount_amount' => '0',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/raw-purchases/'.$purchaseId.'/payments', ['amount' => '6'])
            ->assertCreated();

        $this->putJson('/api/v1/raw-purchases/'.$purchaseId, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-PAID',
            'discount_amount' => '0',
            'tax_percent' => '0',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.grand_total.0', 'The grand total cannot be less than the amount already paid.');

        $this->putJson('/api/v1/raw-purchases/'.$purchaseId, rawPurchasePayload([
            'supplier_id' => $catalog['supplier_id'],
            'store_id' => $catalog['store_id'],
            'invoice_no' => 'RM-PAID',
            'discount_amount' => '0',
            'tax_percent' => '0',
            'paid_amount' => '1',
            'items' => [[
                'item_id' => $catalog['item_id'],
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.paid_amount.0', 'The paid amount field must be missing.');

        $this->assertDatabaseHas('raw_purchases', [
            'id' => $purchaseId,
            'grand_total' => '10.0000',
            'payment_status' => 'Partial',
            'updated_by' => $user->id,
        ]);
    });

    it('returns 422 when a non-creator records a payment', function () {
        $tenant = Tenant::factory()->create();
        $creator = User::factory()->forTenant($tenant)->create();
        $purchase = RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'grand_total' => '10.0000',
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
        actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate, Permission::OnlyCreatorUpdate]);

        $this->postJson('/api/v1/raw-purchases/'.$purchase->id.'/payments', ['amount' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.raw_purchase.0', 'You are not authorized to update this raw purchase.');

        $this->assertDatabaseCount('raw_purchase_payments', 0);
    });

    it('returns 404 when paying another tenant raw purchase', function () {
        actingAsTenantUser(permissions: [Permission::RawPurchasesUpdate]);
        $foreign = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create([
            'grand_total' => '10.0000',
        ]));

        $this->postJson('/api/v1/raw-purchases/'.$foreign->id.'/payments', ['amount' => '1'])
            ->assertNotFound();

        $this->assertDatabaseCount('raw_purchase_payments', 0);
    });

    it('returns 404 when paying a raw purchase for a store the user is not allocated to', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::RawPurchasesUpdate]);
        $allowed = Store::factory()->create(['tenant_id' => $tenant->id]);
        $blocked = Store::factory()->create(['tenant_id' => $tenant->id]);
        $purchase = RawPurchase::withoutEvents(fn () => RawPurchase::factory()->create([
            'tenant_id' => $tenant->id,
            'store_id' => $blocked->id,
            'grand_total' => '10.0000',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]));
        $user->stores()->attach($allowed->id, ['tenant_id' => $tenant->id]);
        AllocatedStores::forget($user);

        $this->postJson('/api/v1/raw-purchases/'.$purchase->id.'/payments', ['amount' => '1'])
            ->assertNotFound();

        $this->assertDatabaseCount('raw_purchase_payments', 0);
    });
});
