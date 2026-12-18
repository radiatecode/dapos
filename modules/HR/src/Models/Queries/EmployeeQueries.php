<?php

namespace DA\HR\Models\Queries;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EmployeeQueries extends BaseQueries
{
    public function __construct()
    {
        parent::__construct(User::class);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateNewestFirst(int $perPage = 15, ?string $name = null): LengthAwarePaginator
    {
        return $this->eloquentBuilder()
            ->with(['orgEmployee.department', 'orgEmployee.designation'])
            ->when(filled($name), fn (Builder $query) => $query->where('name', 'like', '%'.$name.'%'))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForTenant(int $id): User
    {
        /** @var User $user */
        $user = $this->eloquentBuilder()
            ->with(['orgEmployee.department', 'orgEmployee.designation'])
            ->findOrFail($id);

        return $user;
    }
}
