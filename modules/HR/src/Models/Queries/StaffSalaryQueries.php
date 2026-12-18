<?php

namespace DA\HR\Models\Queries;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class StaffSalaryQueries extends BaseQueries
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
            ->with('staffSalary')
            ->when(filled($name), fn (Builder $query) => $query->where('name', 'like', '%'.$name.'%'))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForTenant(int $id): User
    {
        /** @var User $user */
        $user = $this->eloquentBuilder()
            ->with('staffSalary')
            ->findOrFail($id);

        return $user;
    }
}
