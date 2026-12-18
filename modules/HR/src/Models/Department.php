<?php

namespace DA\HR\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use DA\HR\Database\Factories\DepartmentFactory;
use DA\HR\Enums\RecordStatus;
use DA\HR\Models\Queries\DepartmentQueries;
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
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory, OwnershipActionAuthorize, ScopedToCurrentTenant;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => RecordStatus::Active->value,
    ];

    public static function queries(): DepartmentQueries
    {
        return new DepartmentQueries(static::class);
    }

    protected static function newFactory(): DepartmentFactory
    {
        return DepartmentFactory::new();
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
