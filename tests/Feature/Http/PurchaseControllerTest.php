<?php

use App\Enums\Permission;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\PurchasePaymentStatus;
use DA\Inventory\Models\Product;
use DA\Inventory\Models\ProductVariant;
use DA\Inventory\Models\Purchase;
use DA\Inventory\Models\PurchaseOrderItem;
use DA\Inventory\Models\PurchasePayment;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function (string $method, string $uri) {
        $this->json($method, $uri, purchasePayload())->assertUnauthorized();
    })->with([
        ['GET', '/api/v1/purchases'],
        ['GET', '/api/v1/purchases/summary'],
        ['POST', '/api/v1/purchases'],
        ['GET', '/api/v1/purchases/1'],
        ['GET', '/api/v1/purchases/1/pdf'],
        ['POST', '/api/v1/purchases/1/payments'],
        ['PUT', '/api/v1/purchases/1'],
        ['PUT', '/api/v1/purchases/1/status'],
        ['POST', '/api/v1/purchases/delete'],
    ]);

    it('returns 403 when the user lacks the required permission', function () {
        actingAsTenantUser(permissions: [Permission::CategoriesView]);

        $this->getJson('/api/v1/purchases')->assertForbidden();
        $this->getJson('/api/v1/purchases/summary')->assertForbidden();
        $this->get('/api/v1/purchases/1/pdf')->assertForbidden();
        $this->postJson('/api/v1/purchases/1/payments', ['amount' => '1'])->assertForbidden();
    });

    it('returns 403 when marking a purchase received without update permission', function () {
        $user = actingAsTenantUser(permissions: [Permission::PurchasingView]);
        $purchase = Purchase::factory()->create([
            'tenant_id' => $user->tenant_id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->putJson('/api/v1/purchases/'.$purchase->id.'/status', [
            'status' => 'Received',
        ])->assertForbidden();
    });
});

describe('index and show', function () {
    it('lists purchases for the current tenant newest first', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingView]);
        $older = Purchase::factory()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-OLDER']);
        $newer = Purchase::factory()->received()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-NEWER']);
        Purchase::withoutEvents(fn () => Purchase::factory()->create(['po_number' => 'PO-FOREIGN']));

        $this->getJson('/api/v1/purchases')
            ->assertOk()
            ->assertJsonPath('data.0.po_number', 'PO-NEWER')
            ->assertJsonPath('data.0.status', 'Received')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonMissing(['po_number' => 'PO-FOREIGN']);
    });

    it('filters purchases by pending and received status', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingView]);
        Purchase::factory()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-PENDING']);
        Purchase::factory()->received()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-RECEIVED']);

        $this->getJson('/api/v1/purchases?status=Pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.po_number', 'PO-PENDING');

        $this->getJson('/api/v1/purchases?status=Received')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.po_number', 'PO-RECEIVED');
    });

    it('accepts a limit page size and ignores a blank status filter', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingView]);
        Purchase::factory()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-ONE']);
        Purchase::factory()->received()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-TWO']);

        $this->getJson('/api/v1/purchases?limit=1&status=&payment_status=&search=&supplier_id=&date_from=&date_to=')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);
    });

    it('summarizes purchases for the current tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingView]);
        Purchase::factory()->create([
            'tenant_id' => $tenant->id,
            'grand_total' => '10.0000',
            'payment_status' => PurchasePaymentStatus::Unpaid,
        ]);
        Purchase::factory()->received()->create([
            'tenant_id' => $tenant->id,
            'grand_total' => '25.5000',
            'payment_status' => PurchasePaymentStatus::Paid,
        ]);
        Purchase::withoutEvents(fn () => Purchase::factory()->create(['grand_total' => '99.0000']));

        $this->getJson('/api/v1/purchases/summary')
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

    it('filters purchases by supplier, date, and purchase number', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingView]);
        $supplier = Supplier::factory()->create(['tenant_id' => $tenant->id, 'name' => 'North Mill']);
        Purchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'po_number' => 'PO-MATCH',
            'order_date' => '2026-09-01',
        ]);
        Purchase::factory()->create([
            'tenant_id' => $tenant->id,
            'po_number' => 'PO-OTHER',
            'order_date' => '2026-08-01',
        ]);

        $this->getJson('/api/v1/purchases?search=PO-MATCH&supplier_id='.$supplier->id.'&date_from=2026-09-01&date_to=2026-09-30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.po_number', 'PO-MATCH');
    });

    it('returns 422 when the end date is before the start date', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingView]);

        $this->getJson('/api/v1/purchases?date_from=2026-09-30&date_to=2026-09-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
    });

    it('returns 422 when the status filter is invalid', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingView]);

        $this->getJson('/api/v1/purchases?status=Shipped')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    });

    it('returns 404 when tenant A requests a tenant B purchase', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingView]);
        $foreign = Purchase::withoutEvents(fn () => Purchase::factory()->create());

        $this->getJson('/api/v1/purchases/'.$foreign->id)->assertNotFound();
        $this->get('/api/v1/purchases/'.$foreign->id.'/pdf')->assertNotFound();
    });

    it('downloads the purchase order as an a4 portrait pdf', function () {
        SnappyPdf::fake();

        $tenant = Tenant::factory()->create(['name' => 'North Mill Co']);
        $user = actingAsTenantUser($tenant, [Permission::PurchasingView]);
        $supplier = Supplier::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'River Goods',
        ]);
        $store = Store::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Store',
        ]);
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => "Cola <script>alert('x')</script>",
        ]);
        $variant = ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'sku' => 'COLA-1',
            'name' => '500ml',
        ]);
        $purchase = Purchase::factory()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'store_id' => $store->id,
            'po_number' => 'PO-1001',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'grand_total' => '18.5000',
            'paid_amount' => '5.0000',
            'due_amount' => '13.5000',
            'payment_status' => PurchasePaymentStatus::Partial,
            'notes' => 'Deliver before noon',
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'product_variant_id' => $variant->id,
            'quantity' => '2.0000',
            'unit_cost' => '10.0000',
            'total' => '18.5000',
        ]);
        PurchasePayment::factory()->create([
            'tenant_id' => $tenant->id,
            'purchase_id' => $purchase->id,
            'amount' => '5.0000',
            'reference_number' => 'TRX-9',
            'recorded_by' => $user->id,
            'paid_at' => '2026-10-01 09:00:00',
        ]);
        Purchase::withoutEvents(fn () => Purchase::factory()->create(['po_number' => 'PO-FOREIGN']));

        $this->get('/api/v1/purchases/'.$purchase->id.'/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="purchase-order-PO-1001.pdf"');

        SnappyPdf::assertViewIs('inventory::purchases.order');
        SnappyPdf::assertSeeText('North Mill Co');
        SnappyPdf::assertSeeText('PO-1001');
        SnappyPdf::assertSeeText('River Goods');
        SnappyPdf::assertSeeText('Main Store');
        SnappyPdf::assertSeeText('COLA-1');
        SnappyPdf::assertSeeText('18.50');
        SnappyPdf::assertSeeText('Deliver before noon');
        SnappyPdf::assertSeeText('Payment history');
        SnappyPdf::assertSeeText('TRX-9');
        SnappyPdf::assertSee('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;');
        SnappyPdf::assertDontSee("<script>alert('x')</script>");
        SnappyPdf::assertDontSeeText('PO-FOREIGN');

        $options = SnappyPdf::getFacadeRoot()->snappy()->getOptions();

        expect($options['page-size'])->toBe('a4')
            ->and($options['orientation'])->toBe('portrait');
    });
});

describe('store', function () {
    it('creates a purchase and calculates totals for the authenticated tenant', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '2',
                'unit_cost' => '10',
                'discount_amount' => '1',
                'tax_amount' => '0.5',
            ]],
            'tax_percent' => '10',
            'created_by' => 999,
            'subtotal' => '1',
            'grand_total' => '1',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.po_number', 'PO-'.now()->format('Ymd').'-0001')
            ->assertJsonPath('data.order_date', '2026-09-26')
            ->assertJsonPath('data.subtotal', '20.0000')
            ->assertJsonPath('data.discount_amount', '2.0000')
            ->assertJsonPath('data.tax_percent', '10.0000')
            ->assertJsonPath('data.tax_amount', '1.7500')
            ->assertJsonPath('data.grand_total', '19.2500')
            ->assertJsonPath('data.paid_amount', '0.0000')
            ->assertJsonPath('data.due_amount', '19.2500')
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.payment_status', 'Unpaid')
            ->assertJsonPath('data.notes', 'Weekly restock')
            ->assertJsonPath('data.created_by', $user->id)
            ->assertJsonPath('data.creator.name', $user->name)
            ->assertJsonPath('data.creator.email', $user->email)
            ->assertJsonPath('data.updated_by', $user->id)
            ->assertJsonPath('data.supplier.name', $catalog['supplier']->name)
            ->assertJsonPath('data.store.name', $catalog['store']->name)
            ->assertJsonPath('data.items.0.sku', $catalog['variant']->sku)
            ->assertJsonPath('data.items.0.variant.product.name', $catalog['variant']->product->name)
            ->assertJsonPath('data.items.0.total', '19.5000')
            ->assertJsonCount(0, 'data.payments');

        $this->assertDatabaseHas('purchases', [
            'tenant_id' => $tenant->id,
            'po_number' => 'PO-'.now()->format('Ymd').'-0001',
            'created_by' => $user->id,
            'grand_total' => '19.2500',
            'paid_amount' => '0.0000',
            'due_amount' => '19.2500',
            'payment_status' => 'Unpaid',
            'status' => 'Pending',
        ]);
    });

    it('calculates the overall tax from a percentage and rejects a tax amount', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'tax_amount' => '5',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.tax_amount.0', 'The tax amount is calculated from the tax percentage.');

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'tax_percent' => '101',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('tax_percent');
    });

    it('stores inclusive tax on the line without adding it to the line total', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '105',
                'discount_amount' => '0',
                'tax_amount' => '5',
                'tax_included' => true,
            ]],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '105.0000')
            ->assertJsonPath('data.tax_amount', '0.0000')
            ->assertJsonPath('data.grand_total', '105.0000')
            ->assertJsonPath('data.items.0.tax_amount', '5.0000')
            ->assertJsonPath('data.items.0.total', '105.0000');
    });

    it('stores an explicit po number and ordered status', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
            'po_number' => 'PO-CUSTOM',
            'status' => 'Ordered',
            'discount_amount' => '0',
            'paid_amount' => '2',
            'payment_status' => 'Paid',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.po_number', 'PO-CUSTOM')
            ->assertJsonPath('data.status', 'Ordered')
            ->assertJsonPath('data.grand_total', '5.0000')
            ->assertJsonPath('data.paid_amount', '2.0000')
            ->assertJsonPath('data.due_amount', '3.0000')
            ->assertJsonPath('data.payment_status', 'Partial')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', '2.0000')
            ->assertJsonPath('data.payments.0.balance_due', '3.0000');
    });

    it('derives paid when the paid amount equals the grand total', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '5',
            'payment_status' => 'Unpaid',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '5.0000')
            ->assertJsonPath('data.paid_amount', '5.0000')
            ->assertJsonPath('data.due_amount', '0.0000')
            ->assertJsonPath('data.payment_status', 'Paid');
    });

    it('returns 422 when the paid amount exceeds the grand total', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '6',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_amount' => 'The paid amount cannot exceed the grand total.']);
    });

    it('returns 422 when items are missing', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);

        $this->postJson('/api/v1/purchases', purchasePayload(['items' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'At least one purchase item is required.']);
    });

    it('returns 422 when the variant belongs to another tenant', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();
        $foreignVariant = ProductVariant::withoutEvents(function () {
            $product = Product::withoutEvents(fn () => Product::factory()->create());

            return ProductVariant::factory()->create([
                'product_id' => $product->id,
                'tenant_id' => $product->tenant_id,
            ]);
        });

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [[
                'product_variant_id' => $foreignVariant->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.product_variant_id' => 'The selected product variant is invalid.']);
    });

    it('returns 422 when the po number is already used by the tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::PurchasingCreate]);
        Purchase::factory()->create(['tenant_id' => $tenant->id, 'po_number' => 'PO-TAKEN']);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'po_number' => 'PO-TAKEN',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['po_number' => 'The PO number has already been taken.']);
    });

    it('returns 422 when the same item is added on more than one line', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [
                [
                    'product_variant_id' => $catalog['variant']->id,
                    'quantity' => '1',
                    'unit_cost' => '10',
                ],
                [
                    'product_variant_id' => $catalog['variant']->id,
                    'quantity' => '2',
                    'unit_cost' => '10',
                ],
            ],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.product_variant_id' => 'This item is already added in the line.']);
    });

    it('returns 422 when a line discount exceeds the line amount', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '2',
                'unit_cost' => '10',
                'discount_amount' => '25',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.discount_amount' => 'The discount cannot exceed the line amount.']);
    });

    it('returns 422 when the grand total would be negative', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate]);
        $catalog = purchaseCatalog();

        $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '100',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '10',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount_amount' => 'The grand total cannot be negative.']);
    });
});

describe('update', function () {
    it('replaces line items and recalculates totals', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();
        $second = ProductVariant::factory()->create();

        $created = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'po_number' => 'PO-EDIT',
            'discount_amount' => '0',
            'items' => [
                [
                    'product_variant_id' => $catalog['variant']->id,
                    'quantity' => '1',
                    'unit_cost' => '4',
                ],
                [
                    'product_variant_id' => $second->id,
                    'quantity' => '1',
                    'unit_cost' => '6',
                ],
            ],
        ]))->assertCreated();

        $keptId = $created->json('data.items.1.id');

        $this->putJson('/api/v1/purchases/'.$created->json('data.id'), purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'po_number' => 'PO-EDIT',
            'discount_amount' => '1',
            'items' => [[
                'id' => $keptId,
                'product_variant_id' => $second->id,
                'quantity' => '3',
                'unit_cost' => '6',
            ]],
        ]))
            ->assertOk()
            ->assertJsonPath('data.subtotal', '18.0000')
            ->assertJsonPath('data.grand_total', '17.0000')
            ->assertJsonPath('data.paid_amount', '0.0000')
            ->assertJsonPath('data.due_amount', '17.0000')
            ->assertJsonPath('data.payment_status', 'Unpaid')
            ->assertJsonPath('data.updated_by', $user->id)
            ->assertJsonPath('data.created_by', $user->id)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $keptId)
            ->assertJsonPath('data.items.0.total', '18.0000');

        $this->assertDatabaseMissing('purchase_order_items', [
            'id' => $created->json('data.items.0.id'),
        ]);
    });

    it('rejects an update that drops the grand total below the amount already paid', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();

        $created = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '5',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))->assertCreated();

        $this->putJson('/api/v1/purchases/'.$created->json('data.id'), purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'items' => [[
                'id' => $created->json('data.items.0.id'),
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '4',
            ]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_amount' => 'The paid amount cannot exceed the grand total.']);

        $this->assertDatabaseHas('purchases', [
            'id' => $created->json('data.id'),
            'grand_total' => '5.0000',
            'paid_amount' => '5.0000',
        ]);
    });

    it('returns 404 when updating another tenant purchase', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingUpdate]);
        $foreign = Purchase::withoutEvents(fn () => Purchase::factory()->create());
        $catalog = purchaseCatalog();

        $this->putJson('/api/v1/purchases/'.$foreign->id, purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))->assertNotFound();
    });
});

describe('received and pending status', function () {
    it('marks a purchase received and then pending', function () {
        $user = actingAsTenantUser(permissions: [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();

        $purchaseId = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '8',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->putJson('/api/v1/purchases/'.$purchaseId.'/status', ['status' => 'Received'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Received')
            ->assertJsonPath('data.grand_total', '8.0000')
            ->assertJsonPath('data.updated_by', $user->id);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchaseId,
            'status' => 'Received',
        ]);

        $this->putJson('/api/v1/purchases/'.$purchaseId.'/status', ['status' => 'Pending'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'A received purchase cannot change status.']);
    });

    it('returns 422 when the status is invalid', function () {
        $user = actingAsTenantUser(permissions: [Permission::PurchasingUpdate]);
        $purchase = Purchase::factory()->create([
            'tenant_id' => $user->tenant_id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->putJson('/api/v1/purchases/'.$purchase->id.'/status', ['status' => 'Shipped'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'The selected status is invalid.']);
    });

    it('returns 404 when changing the status of another tenant purchase', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingUpdate]);
        $foreign = Purchase::withoutEvents(fn () => Purchase::factory()->create());

        $this->putJson('/api/v1/purchases/'.$foreign->id.'/status', ['status' => 'Received'])
            ->assertNotFound();
    });
});

describe('payments', function () {
    it('records a later payment against the remaining due', function () {
        $user = actingAsTenantUser(permissions: [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();

        $purchaseId = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '400',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '2000',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/purchases/'.$purchaseId.'/payments', [
            'amount' => '600',
            'reference_number' => ' TRX-600 ',
            'note' => 'Second installment',
        ])
            ->assertCreated()
            ->assertJsonPath('data.paid_amount', '1000.0000')
            ->assertJsonPath('data.due_amount', '1000.0000')
            ->assertJsonPath('data.payment_status', 'Partial')
            ->assertJsonCount(2, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', '400.0000')
            ->assertJsonPath('data.payments.0.balance_due', '1600.0000')
            ->assertJsonPath('data.payments.1.amount', '600.0000')
            ->assertJsonPath('data.payments.1.balance_due', '1000.0000')
            ->assertJsonPath('data.payments.1.reference_number', 'TRX-600')
            ->assertJsonPath('data.payments.1.note', 'Second installment')
            ->assertJsonPath('data.payments.1.recorded_by', $user->id)
            ->assertJsonPath('data.payments.1.recorder.name', $user->name);

        $this->assertDatabaseHas('purchase_payments', [
            'purchase_id' => $purchaseId,
            'amount' => '600.0000',
            'reference_number' => 'TRX-600',
            'recorded_by' => $user->id,
        ]);
    });

    it('rejects an amount above the balance due', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();

        $purchaseId = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '400',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '2000',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/purchases/'.$purchaseId.'/payments', ['amount' => '1700'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount' => 'The amount cannot exceed the balance due.']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchaseId,
            'paid_amount' => '400.0000',
            'due_amount' => '1600.0000',
        ]);
    });

    it('rejects a payment when the purchase is already paid', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingCreate, Permission::PurchasingUpdate]);
        $catalog = purchaseCatalog();

        $purchaseId = $this->postJson('/api/v1/purchases', purchasePayload([
            'supplier_id' => $catalog['supplier']->id,
            'store_id' => $catalog['store']->id,
            'discount_amount' => '0',
            'paid_amount' => '5',
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => '1',
                'unit_cost' => '5',
            ]],
        ]))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/purchases/'.$purchaseId.'/payments', ['amount' => '1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount' => 'This purchase has no balance due.']);
    });

    it('rejects an empty or zero payment amount', function (array $payload, string $message) {
        actingAsTenantUser(permissions: [Permission::PurchasingUpdate]);

        $this->postJson('/api/v1/purchases/1/payments', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount' => $message]);
    })->with([
        [[], 'The amount field is required.'],
        [['amount' => '0'], 'The amount must be greater than zero.'],
    ]);

    it('returns 404 when paying another tenant purchase', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingUpdate]);
        $foreign = Purchase::withoutEvents(fn () => Purchase::factory()->create([
            'grand_total' => '10.0000',
            'due_amount' => '10.0000',
        ]));

        $this->postJson('/api/v1/purchases/'.$foreign->id.'/payments', ['amount' => '1'])
            ->assertNotFound();
    });
});

describe('destroy', function () {
    it('deletes purchases and their items for the current tenant', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::PurchasingDelete]);
        $purchase = Purchase::factory()->create(['tenant_id' => $tenant->id]);
        $item = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'product_variant_id' => ProductVariant::factory()->create(['tenant_id' => $tenant->id])->id,
        ]);
        $payment = PurchasePayment::factory()->create([
            'tenant_id' => $tenant->id,
            'purchase_id' => $purchase->id,
            'recorded_by' => $user->id,
        ]);

        $this->postJson('/api/v1/purchases/delete', [
            'action' => 'delete',
            'ids' => [$purchase->id],
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Purchase deleted successfully');

        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
        $this->assertDatabaseMissing('purchase_order_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('purchase_payments', ['id' => $payment->id]);
    });

    it('returns 400 when the delete action is invalid', function () {
        actingAsTenantUser(permissions: [Permission::PurchasingDelete]);

        $this->postJson('/api/v1/purchases/delete', ['action' => 'archive', 'ids' => [1]])
            ->assertBadRequest()
            ->assertJsonPath('message', 'Invalid action');
    });
});

/**
 * @return array{supplier: Supplier, store: Store, variant: ProductVariant}
 */
function purchaseCatalog(): array
{
    return [
        'supplier' => Supplier::factory()->create(),
        'store' => Store::factory()->create(),
        'variant' => ProductVariant::factory()->create(),
    ];
}
