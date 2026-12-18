<?php

namespace DA\HR\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use DA\HR\Database\Factories\OrgEmployeeFactory;
use DA\HR\Enums\EmployeeType;
use DA\HR\Enums\PaymentType;
use DA\HR\Models\Queries\OrgEmployeeQueries;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'department_id',
    'designation_id',
    'joining_date',
    'resignation_date',
    'employee_type',
    'payment_type',
])]
class OrgEmployee extends Model
{
    /** @use HasFactory<OrgEmployeeFactory> */
    use HasFactory, ScopedToCurrentTenant;

    public static function queries(): OrgEmployeeQueries
    {
        return new OrgEmployeeQueries(static::class);
    }

    protected static function newFactory(): OrgEmployeeFactory
    {
        return OrgEmployeeFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'resignation_date' => 'date',
            'employee_type' => EmployeeType::class,
            'payment_type' => PaymentType::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Designation, $this>
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }
}
