<?php

namespace DA\HR\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use DA\HR\Database\Factories\DesignationFactory;
use DA\HR\Enums\RecordStatus;
use DA\HR\Models\Queries\DesignationQueries;
use DA\Inventory\Concerns\OwnershipActionAuthorize;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'description',
    'status',
])]
class Designation extends Model
{
    /** @use HasFactory<DesignationFactory> */
    use HasFactory, OwnershipActionAuthorize, ScopedToCurrentTenant;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => RecordStatus::Active->value,
    ];

    public static function queries(): DesignationQueries
    {
        return new DesignationQueries(static::class);
    }

    protected static function newFactory(): DesignationFactory
    {
        return DesignationFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }

    /**
     * @return HasMany<OrgEmployee, $this>
     */
    public function orgEmployees(): HasMany
    {
        return $this->hasMany(OrgEmployee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
