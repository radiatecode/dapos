<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\HR\Actions\Salary\UpdateStaffSalary;
use DA\HR\Http\Requests\Api\V1\Salary\PreviewSalaryPeriodRequest;
use DA\HR\Http\Requests\Api\V1\Salary\UpdateStaffSalaryRequest;
use DA\HR\Http\Resources\Api\V1\StaffSalaryResource;
use DA\HR\Models\Queries\StaffSalaryQueries;
use DA\HR\Services\SalaryPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StaffSalaryController extends Controller
{
    public function index(Request $request, StaffSalaryQueries $salaries): AnonymousResourceCollection
    {
        $name = $request->string('name')->toString();

        return StaffSalaryResource::collection(
            $salaries->paginateNewestFirst(
                $request->integer('per_page', $request->integer('limit', 15)),
                $name !== '' ? $name : null,
            ),
        );
    }

    public function show(int $id, StaffSalaryQueries $salaries): StaffSalaryResource
    {
        return StaffSalaryResource::make($salaries->findForTenant($id));
    }

    public function update(UpdateStaffSalaryRequest $request, int $id, UpdateStaffSalary $update): StaffSalaryResource
    {
        return StaffSalaryResource::make($update->handle($id, $request->toDTO()));
    }

    public function preview(PreviewSalaryPeriodRequest $request, SalaryPeriod $periods): JsonResponse
    {
        $period = $periods->preview(
            $request->cycle(),
            $request->validated('date'),
            $request->validated('year') !== null ? (int) $request->validated('year') : null,
            $request->validated('month') !== null ? (int) $request->validated('month') : null,
            $request->validated('week') !== null ? (int) $request->validated('week') : null,
        );

        return response()->json([
            'data' => $period,
        ]);
    }
}
