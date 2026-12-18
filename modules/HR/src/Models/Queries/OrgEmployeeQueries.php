<?php

namespace DA\HR\Models\Queries;

use Illuminate\Database\Eloquent\Builder;

class OrgEmployeeQueries extends BaseQueries
{
    public function existsForDepartment(int $departmentId): bool
    {
        return $this->forAuthenticatedTenant()
            ->where('department_id', $departmentId)
            ->exists();
    }

    public function existsForDesignation(int $designationId): bool
    {
        return $this->forAuthenticatedTenant()
            ->where('designation_id', $designationId)
            ->exists();
    }

    private function forAuthenticatedTenant(): Builder
    {
        return $this->eloquentBuilder()
            ->where('tenant_id', auth()->user()->tenant_id);
    }
}
