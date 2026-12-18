<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\HR\Actions\Employee\UpdateEmployeeProfile;
use DA\HR\Http\Requests\Api\V1\Employee\UpdateEmployeeRequest;
use DA\HR\Http\Resources\Api\V1\EmployeeResource;
use DA\HR\Models\Queries\EmployeeQueries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeController extends Controller
{
    public function index(Request $request, EmployeeQueries $employees): AnonymousResourceCollection
    {
        $name = $request->string('name')->toString();

        return EmployeeResource::collection(
            $employees->paginateNewestFirst(
                $request->integer('per_page', $request->integer('limit', 15)),
                $name !== '' ? $name : null,
            ),
        );
    }

    public function show(int $id, EmployeeQueries $employees): EmployeeResource
    {
        return EmployeeResource::make($employees->findForTenant($id));
    }

    public function update(UpdateEmployeeRequest $request, int $id, UpdateEmployeeProfile $update): EmployeeResource
    {
        return EmployeeResource::make($update->handle($id, $request->toDTO()));
    }
}
