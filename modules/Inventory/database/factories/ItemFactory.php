<?php

namespace DA\Inventory\Database\Factories;

use DA\Admin\Models\Tenant;
use DA\Inventory\Models\Brand;
use DA\Inventory\Models\Category;
use DA\Inventory\Models\Item;
use DA\Inventory\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    protected $model = Item::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'tenant_id' => Tenant::factory(),
            'category_id' => fn (array $attributes): int => Category::withoutEvents(
                fn () => Category::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->id,
            ),
            'brand_id' => fn (array $attributes): int => Brand::withoutEvents(
                fn () => Brand::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->id,
            ),
            'unit_id' => fn (array $attributes): int => Unit::withoutEvents(
                fn () => Unit::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->id,
            ),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(),
            'image' => null,
        ];
    }
}
