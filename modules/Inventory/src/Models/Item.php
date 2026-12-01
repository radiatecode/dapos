<?php

namespace DA\Inventory\Models;

use App\Concerns\BelongsToOwner;
use App\Models\Concerns\ScopedToCurrentTenant;
use DA\Inventory\Concerns\OwnershipActionAuthorize;
use DA\Inventory\Database\Factories\ItemFactory;
use DA\Inventory\Models\Queries\ItemQueries;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'category_id',
    'brand_id',
    'unit_id',
    'name',
    'slug',
    'description',
    'image',
])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use BelongsToOwner, HasFactory, OwnershipActionAuthorize, ScopedToCurrentTenant;

    public static function queries(): ItemQueries
    {
        return new ItemQueries(static::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected static function newFactory(): ItemFactory
    {
        return ItemFactory::new();
    }
}
