<?php

namespace DA\Inventory\Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use DA\Admin\Models\Tenant;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Models\Store;
use DA\Inventory\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawPurchase>
 */
class RawPurchaseFactory extends Factory
{
    protected $model = RawPurchase::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'supplier_id' => function (array $attributes): int {
                return Supplier::withoutEvents(
                    fn () => Supplier::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
                );
            },
            'store_id' => function (array $attributes): int {
                return Store::withoutEvents(
                    fn () => Store::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
                );
            },
            'invoice_no' => 'RM-'.fake()->unique()->numerify('######'),
            'purchase_date' => now()->toDateString(),
            'currency' => 'BDT',
            'subtotal' => '10.0000',
            'discount_amount' => '0.0000',
            'tax_percent' => '0.0000',
            'tax_amount' => '0.0000',
            'grand_total' => '10.0000',
            'status' => RawPurchaseStatus::Pending,
            'payment_status' => RawPurchasePaymentStatus::Unpaid,
            'remarks' => null,
            'created_by' => function (array $attributes): int {
                return User::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                    'role' => UserRole::TenantUser,
                ])->id;
            },
            'updated_by' => function (array $attributes): int {
                return $attributes['created_by'];
            },
        ];
    }

    public function ordered(): static
    {
        return $this->state(fn (): array => [
            'status' => RawPurchaseStatus::Ordered,
        ]);
    }

    public function received(): static
    {
        return $this->state(fn (): array => [
            'status' => RawPurchaseStatus::Received,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'payment_status' => RawPurchasePaymentStatus::Paid,
        ]);
    }
}
