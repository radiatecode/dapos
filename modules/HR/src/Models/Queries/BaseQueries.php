<?php

namespace DA\HR\Models\Queries;

use App\Models\Concerns\ResolveQueryBuilder;

class BaseQueries
{
    use ResolveQueryBuilder;

    protected function modelPath(): string
    {
        return 'DA\\HR\\Models\\';
    }
}
