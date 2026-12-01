<?php

namespace DA\Inventory\Database\Factories;

use DA\Inventory\Models\Item;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawPurchaseItem>
 */
class RawPurchaseItemFactory extends Factory
{
    protected $model = RawPurchaseItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => RawPurchase::factory(),
            'item_id' => function (array $attributes): int {
                $tenantId = RawPurchase::query()
                    ->withoutGlobalScopes()
                    ->whereKey($attributes['purchase_order_id'])
                    ->value('tenant_id');

                return Item::withoutEvents(
                    fn () => Item::factory()->create(['tenant_id' => $tenantId])->id,
                );
            },
            'quantity' => '1.0000',
            'unit_cost' => '10.0000',
            'discount_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total' => '10.0000',
        ];
    }
}
