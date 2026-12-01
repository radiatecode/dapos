<?php

namespace DA\Inventory\Models;

use DA\Inventory\Database\Factories\RawPurchaseItemFactory;
use DA\Inventory\Models\Queries\RawPurchaseItemQueries;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_order_id',
    'item_id',
    'quantity',
    'unit_cost',
    'discount_amount',
    'tax_amount',
    'total',
])]
class RawPurchaseItem extends Model
{
    /** @use HasFactory<RawPurchaseItemFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'discount_amount' => 0,
        'tax_amount' => 0,
    ];

    public static function queries(): RawPurchaseItemQueries
    {
        return new RawPurchaseItemQueries(static::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<RawPurchase, $this>
     */
    public function rawPurchase(): BelongsTo
    {
        return $this->belongsTo(RawPurchase::class, 'purchase_order_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    protected static function newFactory(): RawPurchaseItemFactory
    {
        return RawPurchaseItemFactory::new();
    }
}
