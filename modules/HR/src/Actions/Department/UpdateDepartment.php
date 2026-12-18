<?php

namespace DA\HR\Actions\Department;

use DA\HR\DTO\Department\DepartmentDTO;
use DA\HR\Models\Department;
use Illuminate\Validation\ValidationException;

class UpdateDepartment
{
    public function handle(int $id, DepartmentDTO $dto): Department
    {
        $department = Department::queries()->findForTenant($id);

        if (! $department->authorizeAction($department, 'update')) {
            throw ValidationException::withMessages([
                'department' => 'You are not authorized to update this department.',
            ]);
        }

        $department->name = $dto->name;
        $department->description = $dto->description;
        $department->status = $dto->status;
        $department->updated_by = auth()->id();
        $department->save();

        return $department->refresh();
    }
}
