<?php

namespace DA\HR\Actions\Designation;

use DA\HR\DTO\Designation\DesignationDTO;
use DA\HR\Models\Designation;
use Illuminate\Validation\ValidationException;

class UpdateDesignation
{
    public function handle(int $id, DesignationDTO $dto): Designation
    {
        $designation = Designation::queries()->findForTenant($id);

        if (! $designation->authorizeAction($designation, 'update')) {
            throw ValidationException::withMessages([
                'designation' => 'You are not authorized to update this designation.',
            ]);
        }

        $designation->name = $dto->name;
        $designation->description = $dto->description;
        $designation->status = $dto->status;
        $designation->updated_by = auth()->id();
        $designation->save();

        return $designation->refresh();
    }
}
