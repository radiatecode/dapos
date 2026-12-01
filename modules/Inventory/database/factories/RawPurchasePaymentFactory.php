<?php

namespace DA\Inventory\Database\Factories;

use App\Models\User;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\RawPurchasePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawPurchasePayment>
 */
class RawPurchasePaymentFactory extends Factory
{
    protected $model = RawPurchasePayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => function (array $attributes): int {
                return (int) RawPurchase::query()
                    ->withoutGlobalScopes()
                    ->findOrFail($attributes['raw_purchases_id'])
                    ->tenant_id;
            },
            'raw_purchases_id' => RawPurchase::factory(),
            'amount' => '1.0000',
            'reference_number' => null,
            'note' => null,
            'paid_at' => now(),
            'recorded_by' => User::factory(),
        ];
    }
}
