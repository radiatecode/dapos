<?php

namespace DA\HR\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use DA\HR\Database\Factories\StaffSalaryFactory;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'cycle',
    'amount_mode',
    'amount',
    'is_active',
])]
class StaffSalary extends Model
{
    /** @use HasFactory<StaffSalaryFactory> */
    use HasFactory, ScopedToCurrentTenant;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected static function newFactory(): StaffSalaryFactory
    {
        return StaffSalaryFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle' => SalaryCycle::class,
            'amount_mode' => SalaryAmountMode::class,
            'amount' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
