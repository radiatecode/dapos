<?php

namespace DA\HR\Actions\Employee;

use App\Models\User;
use DA\HR\DTO\Employee\EmployeeProfileDTO;
use DA\HR\Models\OrgEmployee;
use DA\HR\Models\Queries\EmployeeQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateEmployeeProfile
{
    public function handle(int $userId, EmployeeProfileDTO $dto): User
    {
        return DB::transaction(function () use ($userId, $dto): User {
            $user = (new EmployeeQueries)->findForTenant($userId);

            if ($user->is_super_admin) {
                throw ValidationException::withMessages([
                    'user' => 'Super admin cannot be updated.',
                ]);
            }

            $user->name = $dto->name;
            $user->phone = $dto->phone;
            $user->address = $dto->address;
            $user->city = $dto->city;
            $user->state = $dto->state;
            $user->zip = $dto->zip;
            $user->country = $dto->country ?? $user->country ?? 'BD';
            $user->save();

            $profile = $user->orgEmployee ?? new OrgEmployee;
            $profile->tenant_id = $user->tenant_id;
            $profile->user_id = $user->id;
            $profile->department_id = $dto->departmentId;
            $profile->designation_id = $dto->designationId;
            $profile->joining_date = $dto->joiningDate;
            $profile->resignation_date = $dto->resignationDate;
            $profile->employee_type = $dto->employeeType;
            $profile->payment_type = $dto->paymentType;
            $profile->save();

            return $user->fresh(['orgEmployee.department', 'orgEmployee.designation']);
        });
    }
}
