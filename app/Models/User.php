<?php

namespace App\Models;

use App\Models\Concerns\HasPermissions;
use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\Queries\UserQueries;
use App\Models\Scopes\AllocatedStoreScope;
use DA\HR\Models\OrgEmployee;
use DA\HR\Models\StaffSalary;
use DA\Inventory\Models\Store;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Users belong to at most one tenant via tenant_id. Queries are filtered by
 * the current TenantContext when it is set. Auth and platform operations
 * run without context and therefore see every user.
 */
#[Fillable(['name', 'email', 'password', 'photo', 'phone', 'address', 'city', 'state', 'zip', 'country'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPermissions, Notifiable, ScopedToCurrentTenant;

    public static function queries(): UserQueries
    {
        return new UserQueries(static::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return $this->is_active !== false;
    }

    /**
     * Stores this user is allowed to manage. An empty relation means every store.
     *
     * The allocation scope is removed so the saved assignment stays visible to
     * the person editing users, including stores outside that person's own limit.
     *
     * @return BelongsToMany<Store, $this>
     */
    public function stores(): BelongsToMany
    {
        $relation = $this->belongsToMany(Store::class, 'store_user')
            ->withPivot('tenant_id')
            ->withTimestamps();

        $relation->getQuery()->withoutGlobalScope(AllocatedStoreScope::class);

        return $relation;
    }

    /**
     * @return HasOne<OrgEmployee, $this>
     */
    public function orgEmployee(): HasOne
    {
        return $this->hasOne(OrgEmployee::class);
    }

    /**
     * @return HasOne<StaffSalary, $this>
     */
    public function staffSalary(): HasOne
    {
        return $this->hasOne(StaffSalary::class);
    }
}
