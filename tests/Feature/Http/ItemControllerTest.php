<?php

use App\Enums\Permission;
use App\Models\User;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;
use DA\Inventory\Models\Brand;
use DA\Inventory\Models\Category;
use DA\Inventory\Models\Item;
use DA\Inventory\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * @return array{category_id: int, brand_id: int, unit_id: int}
 */
function itemCatalogIds(?int $tenantId = null): array
{
    $tenantId ??= auth()->user()->tenant_id;

    return [
        'category_id' => Category::factory()->create(['tenant_id' => $tenantId])->id,
        'brand_id' => Brand::factory()->create(['tenant_id' => $tenantId])->id,
        'unit_id' => Unit::factory()->create(['tenant_id' => $tenantId])->id,
    ];
}

describe('authentication and authorization', function () {
    it('returns 401 when no token is provided', function (string $method, string $uri) {
        $this->json($method, $uri, itemPayload())->assertUnauthorized();
    })->with([
        ['GET', '/api/v1/items'],
        ['POST', '/api/v1/items'],
        ['GET', '/api/v1/items/1'],
        ['PUT', '/api/v1/items/1'],
        ['POST', '/api/v1/items/delete'],
    ]);

    it('returns 403 when the user lacks the required permission', function () {
        actingAsTenantUser(permissions: [Permission::ProductsView]);

        $this->getJson('/api/v1/items')->assertForbidden();
        $this->postJson('/api/v1/items', itemPayload())->assertForbidden();
    });

    it('returns 403 when the subscription does not include items', function () {
        $user = actingAsTenantUser(permissions: [Permission::ItemsView]);
        $subscription = $user->tenant->subscription;
        $subscription->features = collect($subscription->features ?? [])
            ->map(fn (mixed $feature): string => $feature instanceof BackedEnum ? $feature->value : (string) $feature)
            ->reject(fn (string $feature): bool => $feature === Features::ITEMS->value)
            ->values()
            ->all();
        $subscription->save();
        $user->unsetRelation('tenant');

        $this->getJson('/api/v1/items')
            ->assertForbidden()
            ->assertJsonPath('message', 'This feature is not available on the current subscription.');
    });
});

describe('index and show', function () {
    it('lists items for the current tenant newest first', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $older = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Older']);
        $newer = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Newer']);
        Item::withoutEvents(fn () => Item::factory()->create([
            'name' => 'Other tenant',
        ]));

        $this->getJson('/api/v1/items')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonMissing(['name' => 'Other tenant']);
    });

    it('searches items by name', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $flour = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Wheat Flour']);
        Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sugar']);

        $this->getJson('/api/v1/items?search=Wheat')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $flour->id);
    });

    it('filters items by name', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $flour = Item::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Wheat Flour',
        ]);
        Item::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Sugar',
        ]);

        $this->getJson('/api/v1/items?name=Wheat')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $flour->id)
            ->assertJsonPath('data.0.name', 'Wheat Flour');
    });

    it('filters items by category, brand, and unit', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $match = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Match item']);
        Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Other item']);

        $this->getJson('/api/v1/items?category_id='.$match->category_id.'&brand_id='.$match->brand_id.'&unit_id='.$match->unit_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);

        $this->getJson('/api/v1/items?search=&category_id=&brand_id=&unit_id=')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });

    it('treats wildcard characters in the name filter literally', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $discounted = Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Flour 50% off']);
        Item::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Flour 500g']);

        $this->getJson('/api/v1/items?name=50%25')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $discounted->id);
    });

    it('accepts the limit query used by the data table', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        Item::factory()->count(2)->create(['tenant_id' => $tenant->id]);

        $this->getJson('/api/v1/items?limit=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonCount(1, 'data');
    });

    it('returns the item with category, brand, and unit', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsView]);
        $item = Item::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Wheat Flour',
        ]);

        $this->getJson('/api/v1/items/'.$item->id)
            ->assertOk()
            ->assertJsonPath('data.id', $item->id)
            ->assertJsonPath('data.name', 'Wheat Flour')
            ->assertJsonPath('data.category.id', $item->category_id)
            ->assertJsonPath('data.brand.id', $item->brand_id)
            ->assertJsonPath('data.unit.id', $item->unit_id);
    });

    it('returns 404 when tenant A requests a tenant B item', function () {
        $tenantA = Tenant::factory()->create();
        actingAsTenantUser($tenantA, [Permission::ItemsView]);
        $foreign = Item::withoutEvents(fn () => Item::factory()->create());

        $this->getJson('/api/v1/items/'.$foreign->id)->assertNotFound();
    });
});

describe('store', function () {
    it('creates an item and generates a slug from the name', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::ItemsCreate]);
        $catalog = itemCatalogIds($tenant->id);

        $this->postJson('/api/v1/items', itemPayload($catalog))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Wheat Flour')
            ->assertJsonPath('data.slug', 'wheat-flour')
            ->assertJsonPath('data.category_id', $catalog['category_id'])
            ->assertJsonPath('data.brand_id', $catalog['brand_id'])
            ->assertJsonPath('data.unit_id', $catalog['unit_id'])
            ->assertJsonPath('data.created_by', $user->id)
            ->assertJsonPath('data.updated_by', $user->id);

        $this->assertDatabaseHas('items', [
            'name' => 'Wheat Flour',
            'slug' => 'wheat-flour',
            'tenant_id' => $tenant->id,
            'category_id' => $catalog['category_id'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    });

    it('stores the item image', function () {
        Storage::fake('public');
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsCreate]);
        $image = UploadedFile::fake()->image('flour.jpg');

        $response = $this->post('/api/v1/items', itemPayload([
            ...itemCatalogIds($tenant->id),
            'image' => $image,
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();

        $storedImage = $response->json('data.image');

        expect($storedImage)->toBeString();
        Storage::disk('public')->assertExists($storedImage);
    });

    it('returns 422 when required fields are missing', function () {
        actingAsTenantUser(permissions: [Permission::ItemsCreate]);

        $this->postJson('/api/v1/items', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name field is required.')
            ->assertJsonPath('errors.category_id.0', 'The category field is required.')
            ->assertJsonPath('errors.brand_id.0', 'The brand field is required.')
            ->assertJsonPath('errors.unit_id.0', 'The unit field is required.');
    });

    it('returns 422 when the slug is already taken', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsCreate]);
        Item::factory()->create([
            'tenant_id' => $tenant->id,
            'slug' => 'wheat-flour',
        ]);

        $this->postJson('/api/v1/items', itemPayload(itemCatalogIds($tenant->id)))
            ->assertUnprocessable()
            ->assertJsonPath('errors.slug.0', 'The slug has already been taken.');

        $this->assertDatabaseCount('items', 1);
    });

    it('allows the same slug for another tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsCreate]);
        Item::withoutEvents(fn () => Item::factory()->create([
            'slug' => 'wheat-flour',
            'name' => 'Wheat Flour',
        ]));

        $this->postJson('/api/v1/items', itemPayload(itemCatalogIds($tenant->id)))
            ->assertCreated()
            ->assertJsonPath('data.slug', 'wheat-flour');

        $this->assertDatabaseHas('items', [
            'slug' => 'wheat-flour',
            'tenant_id' => $tenant->id,
        ]);
    });

    it('returns 422 when the category belongs to another tenant', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsCreate]);
        $catalog = itemCatalogIds($tenant->id);
        $foreignCategory = Category::withoutEvents(fn () => Category::factory()->create());

        $this->postJson('/api/v1/items', itemPayload([
            ...$catalog,
            'category_id' => $foreignCategory->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.category_id.0', 'The selected category is invalid.');
    });
});

describe('update and destroy', function () {
    it('updates the item', function () {
        $tenant = Tenant::factory()->create();
        $user = actingAsTenantUser($tenant, [Permission::ItemsUpdate]);
        $item = Item::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Old',
            'slug' => 'old',
        ]);

        $this->putJson('/api/v1/items/'.$item->id, itemPayload([
            'category_id' => $item->category_id,
            'brand_id' => $item->brand_id,
            'unit_id' => $item->unit_id,
            'name' => 'Updated Flour',
            'description' => 'Refined wheat flour',
        ]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Flour')
            ->assertJsonPath('data.slug', 'updated-flour')
            ->assertJsonPath('data.updated_by', $user->id);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'name' => 'Updated Flour',
            'slug' => 'updated-flour',
            'description' => 'Refined wheat flour',
            'tenant_id' => $tenant->id,
            'updated_by' => $user->id,
        ]);
    });

    it('returns 404 when updating another tenants item', function () {
        $tenantA = Tenant::factory()->create();
        actingAsTenantUser($tenantA, [Permission::ItemsUpdate]);
        $foreign = Item::withoutEvents(fn () => Item::factory()->create());

        $this->putJson('/api/v1/items/'.$foreign->id, itemPayload(itemCatalogIds($tenantA->id)))
            ->assertNotFound();
    });

    it('returns 422 when a non-creator updates an item', function () {
        $tenant = Tenant::factory()->create();
        $creator = User::factory()->forTenant($tenant)->create();
        $item = Item::factory()->create([
            'tenant_id' => $tenant->id,
            'created_by' => $creator->id,
            'name' => 'Old',
            'slug' => 'old',
        ]);
        actingAsTenantUser($tenant, [Permission::ItemsUpdate, Permission::OnlyCreatorUpdate]);

        $this->putJson('/api/v1/items/'.$item->id, itemPayload([
            'category_id' => $item->category_id,
            'brand_id' => $item->brand_id,
            'unit_id' => $item->unit_id,
            'name' => 'Updated Flour',
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.item.0', 'You are not authorized to update this item.');

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'name' => 'Old',
        ]);
    });

    it('deletes the item', function () {
        $tenant = Tenant::factory()->create();
        actingAsTenantUser($tenant, [Permission::ItemsDelete]);
        $item = Item::factory()->create(['tenant_id' => $tenant->id]);

        $this->postJson('/api/v1/items/delete', [
            'action' => 'delete',
            'ids' => [$item->id],
        ])->assertOk();

        $this->assertDatabaseMissing('items', ['id' => $item->id]);
    });

    it('returns 422 when a non-creator deletes an item', function () {
        $tenant = Tenant::factory()->create();
        $creator = User::factory()->forTenant($tenant)->create();
        $item = Item::factory()->create([
            'tenant_id' => $tenant->id,
            'created_by' => $creator->id,
        ]);
        actingAsTenantUser($tenant, [Permission::ItemsDelete, Permission::OnlyCreatorDelete]);

        $this->postJson('/api/v1/items/delete', [
            'action' => 'delete',
            'ids' => [$item->id],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.item.0', 'You are not authorized to delete this item.');

        $this->assertModelExists($item);
    });

    it('rejects a delete request with an invalid action', function () {
        actingAsTenantUser(permissions: [Permission::ItemsDelete]);

        $this->postJson('/api/v1/items/delete', [
            'action' => 'archive',
            'ids' => [1],
        ])->assertStatus(400);
    });
});
