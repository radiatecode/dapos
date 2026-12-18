<?php

namespace DA\HR\Actions\Designation;

use DA\HR\Models\Designation;
use DA\HR\Models\OrgEmployee;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class DeleteDesignation
{
    /**
     * @param  list<int>  $ids
     */
    public function handle(array $ids): void
    {
        foreach ($ids as $id) {
            $designation = Designation::queries()->findForTenant((int) $id);

            if (! $designation->authorizeAction($designation, 'delete')) {
                throw ValidationException::withMessages([
                    'designation' => 'You are not authorized to delete this designation.',
                ]);
            }

            if (OrgEmployee::queries()->existsForDesignation($designation->id)) {
                throw ValidationException::withMessages([
                    'ids' => 'This designation cannot be deleted because it is used by an employee.',
                ]);
            }

            try {
                $designation->delete();
            } catch (QueryException $exception) {
                if (! $this->isForeignKeyViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'ids' => 'This designation cannot be deleted because it is used by an employee.',
                ]);
            }
        }
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000' || $driverCode === 1451 || $driverCode === 19;
    }
}
