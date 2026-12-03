<?php

namespace DA\Inventory\Models;

use App\Concerns\BelongsToOwner;
use App\Models\Concerns\RestrictsToAllocatedStore;
use App\Models\Concerns\ScopedToCurrentTenant;
use DA\Inventory\Concerns\OwnershipActionAuthorize;
use DA\Inventory\Database\Factories\RawPurchaseFactory;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Models\Queries\RawPurchaseQueries;
use DA\Inventory\Services\Decimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'supplier_id',
    'store_id',
    'invoice_no',
    'purchase_date',
    'currency',
    'subtotal',
    'discount_amount',
    'tax_percent',
    'tax_amount',
    'grand_total',
    'status',
    'payment_status',
    'remarks',
])]
class RawPurchase extends Model
{
    /** @use HasFactory<RawPurchaseFactory> */
    use BelongsToOwner, HasFactory, OwnershipActionAuthorize, RestrictsToAllocatedStore, ScopedToCurrentTenant;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'discount_amount' => 0,
        'tax_percent' => 0,
        'tax_amount' => 0,
        'status' => 'Pending',
        'payment_status' => 'Unpaid',
    ];

    public static function queries(): RawPurchaseQueries
    {
        return new RawPurchaseQueries(static::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'subtotal' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'tax_percent' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'grand_total' => 'decimal:4',
            'status' => RawPurchaseStatus::class,
            'payment_status' => RawPurchasePaymentStatus::class,
        ];
    }

    /**
     * Paid amount comes from the payment ledger. Report queries select it as paid_amount.
     */
    protected function dueAmount(): Attribute
    {
        return Attribute::get(function (): string {
            $paid = $this->getAttributes()['paid_amount'] ?? null;

            if ($paid === null && $this->relationLoaded('payments')) {
                $paid = $this->payments->sum(fn (RawPurchasePayment $payment): string => (string) $payment->amount);
            }

            return Decimal::sub($this->grand_total, Decimal::normalize($paid ?? 0));
        });
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return HasMany<RawPurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RawPurchaseItem::class, 'purchase_order_id');
    }

    /**
     * @return HasMany<RawPurchasePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(RawPurchasePayment::class, 'raw_purchases_id')
            ->orderBy('paid_at')
            ->orderBy('id');
    }

    protected static function newFactory(): RawPurchaseFactory
    {
        return RawPurchaseFactory::new();
    }
}
