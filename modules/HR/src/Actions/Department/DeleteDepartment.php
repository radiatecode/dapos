<?php

namespace DA\HR\Actions\Department;

use DA\HR\Models\Department;
use DA\HR\Models\OrgEmployee;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class DeleteDepartment
{
    /**
     * @param  list<int>  $ids
     */
    public function handle(array $ids): void
    {
        foreach ($ids as $id) {
            $department = Department::queries()->findForTenant((int) $id);

            if (! $department->authorizeAction($department, 'delete')) {
                throw ValidationException::withMessages([
                    'department' => 'You are not authorized to delete this department.',
                ]);
            }

            if (OrgEmployee::queries()->existsForDepartment($department->id)) {
                throw ValidationException::withMessages([
                    'ids' => 'This department cannot be deleted because it is used by an employee.',
                ]);
            }

            try {
                $department->delete();
            } catch (QueryException $exception) {
                if (! $this->isForeignKeyViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'ids' => 'This department cannot be deleted because it is used by an employee.',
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
