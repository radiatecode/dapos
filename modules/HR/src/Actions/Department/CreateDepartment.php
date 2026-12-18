<?php

namespace DA\HR\Actions\Department;

use DA\HR\DTO\Department\DepartmentDTO;
use DA\HR\Models\Department;

class CreateDepartment
{
    public function handle(DepartmentDTO $dto): Department
    {
        $userId = auth()->id();

        $department = new Department;
        $department->tenant_id = auth()->user()->tenant_id;
        $department->name = $dto->name;
        $department->description = $dto->description;
        $department->status = $dto->status;
        $department->created_by = $userId;
        $department->updated_by = $userId;
        $department->save();

        return $department;
    }
}
