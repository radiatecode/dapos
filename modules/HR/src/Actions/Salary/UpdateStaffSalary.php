<?php

namespace DA\HR\Actions\Salary;

use App\Models\User;
use DA\HR\DTO\Salary\StaffSalaryDTO;
use DA\HR\Enums\SalaryAmountMode;
use DA\HR\Models\Queries\StaffSalaryQueries;
use DA\HR\Models\StaffSalary;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateStaffSalary
{
    public function handle(int $userId, StaffSalaryDTO $dto): User
    {
        return DB::transaction(function () use ($userId, $dto): User {
            $user = (new StaffSalaryQueries)->findForTenant($userId);

            if ($user->is_super_admin) {
                throw ValidationException::withMessages([
                    'user' => 'Super admin cannot be updated.',
                ]);
            }

            $salary = $user->staffSalary ?? new StaffSalary;
            $salary->tenant_id = $user->tenant_id;
            $salary->user_id = $user->id;
            $salary->cycle = $dto->cycle;
            $salary->amount_mode = $dto->amountMode;
            $salary->amount = $dto->amountMode === SalaryAmountMode::Fixed ? $dto->amount : null;
            $salary->is_active = $dto->isActive;
            $salary->save();

            return $user->fresh('staffSalary');
        });
    }
}
