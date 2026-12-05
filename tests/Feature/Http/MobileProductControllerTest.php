<?php

use App\Enums\Permission;
use DA\Admin\Models\Tenant;
use DA\Inventory\Models\InventoryBalance;
use DA\Inventory\Models\Product;
use DA\Inventory\Models\ProductVariant;
use DA\Inventory\Models\Sale;
use DA\Inventory\Models\SaleItem;

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function (string $method, string $uri) {
        $this->json($method, $uri)->assertUnauthorized();
    })->with([
        ['POST', '/api/v1/mobile/products/delete'],
        ['GET', '/api/v1/mobile/products/by-barcode/ABC123'],
    ]);

    it('returns 403 when the user lacks the required permission', function () {
        actingAsTenantUser(permissions: [Permission::ProductsView]);

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'delete',
            'ids' => [1],
        ])->assertForbidden();
    });
});

describe('delete', function () {
    it('soft deletes the product and its variants', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsDelete]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $variant = ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
        ]);

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'delete',
            'ids' => [$product->id],
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Product deleted successfully');

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertSoftDeleted('product_variants', ['id' => $variant->id]);
    });

    it('returns 422 when the product still has stock', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsDelete]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $variant = ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
        ]);
        InventoryBalance::factory()->create([
            'tenant_id' => $tenant->id,
            'product_variant_id' => $variant->id,
            'quantity' => '4.0000',
            'available_quantity' => '4.0000',
        ]);

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'delete',
            'ids' => [$product->id],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.ids.0', 'This product still has stock and cannot be deleted.');

        $this->assertNotSoftDeleted('products', ['id' => $product->id]);
    });

    it('returns 422 when the product has been sold', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsDelete]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $variant = ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
        ]);
        $sale = Sale::factory()->create(['tenant_id' => $tenant->id]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'tenant_id' => $tenant->id,
            'product_variant_id' => $variant->id,
            'product_id' => $product->id,
        ]);

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'delete',
            'ids' => [$product->id],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.ids.0', 'This product is used in sales, purchases, adjustments or returns and cannot be deleted.');
    });

    it('returns 404 when the product belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsDelete]);
        $foreign = Product::factory()->create();

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'delete',
            'ids' => [$foreign->id],
        ])->assertNotFound();

        $this->assertNotSoftDeleted('products', ['id' => $foreign->id]);
    });

    it('rejects a delete request with an invalid action', function () {
        actingAsTenantUser(permissions: [Permission::ProductsDelete]);

        $this->postJson('/api/v1/mobile/products/delete', [
            'action' => 'archive',
            'ids' => [1],
        ])->assertStatus(400);
    });
});

describe('barcode lookup', function () {
    it('finds a variant by barcode regardless of letter case', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsView]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Milk']);
        $variant = ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'barcode' => 'AbC123',
            'selling_price' => '25.0000',
        ]);

        $this->getJson('/api/v1/mobile/products/by-barcode/abc123')
            ->assertOk()
            ->assertJsonPath('data.matched_variant_id', $variant->id)
            ->assertJsonPath('data.product.id', $product->id)
            ->assertJsonPath('data.product.name', 'Milk');
    });

    it('returns 404 when no variant has the code', function () {
        actingAsTenantUser(permissions: [Permission::ProductsView]);

        $this->getJson('/api/v1/mobile/products/by-barcode/missing')->assertNotFound();
    });

    it('returns 404 when the barcode belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsView]);
        $foreign = ProductVariant::factory()->create(['barcode' => 'FOREIGN1']);

        $this->getJson('/api/v1/mobile/products/by-barcode/'.$foreign->barcode)->assertNotFound();
    });

    it('still returns an inactive product so the catalogue can open it', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ProductsView]);
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'is_active' => false,
        ]);
        ProductVariant::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'barcode' => 'INACTIVE1',
        ]);

        $this->getJson('/api/v1/mobile/products/by-barcode/INACTIVE1')
            ->assertOk()
            ->assertJsonPath('data.product.is_active', false);
    });
});
