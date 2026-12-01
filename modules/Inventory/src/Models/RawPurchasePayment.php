<?php

namespace DA\Inventory\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use DA\Inventory\Database\Factories\RawPurchasePaymentFactory;
use DA\Inventory\Models\Queries\RawPurchasePaymentQueries;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'raw_purchases_id',
    'amount',
    'reference_number',
    'note',
    'paid_at',
    'recorded_by',
])]
class RawPurchasePayment extends Model
{
    /** @use HasFactory<RawPurchasePaymentFactory> */
    use HasFactory, ScopedToCurrentTenant;

    public static function queries(): RawPurchasePaymentQueries
    {
        return new RawPurchasePaymentQueries(static::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RawPurchase, $this>
     */
    public function rawPurchase(): BelongsTo
    {
        return $this->belongsTo(RawPurchase::class, 'raw_purchases_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    protected static function newFactory(): RawPurchasePaymentFactory
    {
        return RawPurchasePaymentFactory::new();
    }
}
