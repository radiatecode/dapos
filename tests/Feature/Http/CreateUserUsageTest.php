<?php

use App\Enums\Permission;
use DA\Admin\Enums\Features;
use DA\Admin\Models\Tenant;

it('creates a user and records users usage without requiring a period', function () {
    $tenant = Tenant::factory()->create();
    actingAsTenantUser($tenant, [Permission::UsersCreate]);

    $this->postJson('/api/v1/users', tenantUserPayload())
        ->assertCreated()
        ->assertJsonPath('data.email', 'cashier@shop.test');

    $this->assertDatabaseHas('users', [
        'email' => 'cashier@shop.test',
        'tenant_id' => $tenant->id,
    ]);

    $this->assertDatabaseHas('tenant_usages', [
        'tenant_id' => $tenant->id,
        'feature' => Features::USERS->value,
        'usage' => 1,
    ]);
});
