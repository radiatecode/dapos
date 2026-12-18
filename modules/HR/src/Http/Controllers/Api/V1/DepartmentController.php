<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\HR\Actions\Department\CreateDepartment;
use DA\HR\Actions\Department\DeleteDepartment;
use DA\HR\Actions\Department\UpdateDepartment;
use DA\HR\Enums\RecordStatus;
use DA\HR\Http\Requests\Api\V1\Department\StoreDepartmentRequest;
use DA\HR\Http\Requests\Api\V1\Department\UpdateDepartmentRequest;
use DA\HR\Http\Resources\Api\V1\DepartmentResource;
use DA\HR\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $name = $request->string('name')->toString();
        $status = RecordStatus::tryFrom($request->integer('status'));

        return DepartmentResource::collection(
            Department::queries()->paginateNewestFirst(
                $request->integer('per_page', $request->integer('limit', 15)),
                $name !== '' ? $name : null,
                $status,
            ),
        );
    }

    public function store(StoreDepartmentRequest $request, CreateDepartment $create): JsonResponse
    {
        $department = $create->handle($request->toDTO());

        return DepartmentResource::make($department)
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): DepartmentResource
    {
        return DepartmentResource::make(Department::queries()->findForTenant($id));
    }

    public function update(UpdateDepartmentRequest $request, int $id, UpdateDepartment $update): DepartmentResource
    {
        return DepartmentResource::make($update->handle($id, $request->toDTO()));
    }

    public function destroy(Request $request, DeleteDepartment $delete): JsonResponse
    {
        if ($request->input('action') !== 'delete') {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid action',
            ], Response::HTTP_BAD_REQUEST);
        }

        $delete->handle($request->input('ids', []));

        return response()->json([
            'status' => 'success',
            'message' => 'Department deleted successfully',
        ]);
    }
}
