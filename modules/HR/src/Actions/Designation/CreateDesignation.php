<?php

namespace DA\HR\Actions\Designation;

use DA\HR\DTO\Designation\DesignationDTO;
use DA\HR\Models\Designation;

class CreateDesignation
{
    public function handle(DesignationDTO $dto): Designation
    {
        $userId = auth()->id();

        $designation = new Designation;
        $designation->tenant_id = auth()->user()->tenant_id;
        $designation->name = $dto->name;
        $designation->description = $dto->description;
        $designation->status = $dto->status;
        $designation->created_by = $userId;
        $designation->updated_by = $userId;
        $designation->save();

        return $designation;
    }
}
