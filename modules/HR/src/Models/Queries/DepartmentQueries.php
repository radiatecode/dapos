<?php

namespace DA\HR\Models\Queries;

use DA\HR\Enums\RecordStatus;
use DA\HR\Models\Department;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class DepartmentQueries extends BaseQueries
{
    /**
     * @return LengthAwarePaginator<int, Department>
     */
    public function paginateNewestFirst(int $perPage = 15, ?string $name = null, ?RecordStatus $status = null): LengthAwarePaginator
    {
        return $this->forAuthenticatedTenant()
            ->when(filled($name), fn (Builder $query) => $query->where('name', 'like', '%'.$name.'%'))
            ->when($status instanceof RecordStatus, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForTenant(int $id): Department
    {
        /** @var Department $department */
        $department = $this->forAuthenticatedTenant()->findOrFail($id);

        return $department;
    }

    private function forAuthenticatedTenant(): Builder
    {
        return $this->eloquentBuilder()
            ->where('tenant_id', auth()->user()->tenant_id);
    }
}
