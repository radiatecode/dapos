<?php

namespace DA\HR\Models;

use App\Models\Concerns\ScopedToCurrentTenant;
use App\Models\User;
use Carbon\CarbonInterface;
use DA\HR\Database\Factories\SalaryPaymentFactory;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Models\Queries\SalaryPaymentQueries;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'amount',
    'paid_on',
    'note',
])]
class SalaryPayment extends Model
{
    /** @use HasFactory<SalaryPaymentFactory> */
    use HasFactory, ScopedToCurrentTenant;

    public static function queries(): SalaryPaymentQueries
    {
        return new SalaryPaymentQueries(static::class);
    }

    protected static function newFactory(): SalaryPaymentFactory
    {
        return SalaryPaymentFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle' => SalaryCycle::class,
            'amount_mode' => SalaryAmountMode::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'paid_on' => 'date',
            'amount' => 'decimal:4',
            'payable_amount' => 'decimal:4',
        ];
    }

    public function periodLabel(): string
    {
        $start = $this->period_start;
        $end = $this->period_end;

        if (! $start instanceof CarbonInterface || ! $end instanceof CarbonInterface) {
            return '';
        }

        $label = $start->format('j M Y');

        if (! $start->isSameDay($end)) {
            $label .= ' – '.$end->format('j M Y');
        }

        return $label;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
