<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\HR\Actions\Designation\CreateDesignation;
use DA\HR\Actions\Designation\DeleteDesignation;
use DA\HR\Actions\Designation\UpdateDesignation;
use DA\HR\Enums\RecordStatus;
use DA\HR\Http\Requests\Api\V1\Designation\StoreDesignationRequest;
use DA\HR\Http\Requests\Api\V1\Designation\UpdateDesignationRequest;
use DA\HR\Http\Resources\Api\V1\DesignationResource;
use DA\HR\Models\Designation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DesignationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $name = $request->string('name')->toString();
        $status = RecordStatus::tryFrom($request->integer('status'));

        return DesignationResource::collection(
            Designation::queries()->paginateNewestFirst(
                $request->integer('per_page', $request->integer('limit', 15)),
                $name !== '' ? $name : null,
                $status,
            ),
        );
    }

    public function store(StoreDesignationRequest $request, CreateDesignation $create): JsonResponse
    {
        $designation = $create->handle($request->toDTO());

        return DesignationResource::make($designation)
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): DesignationResource
    {
        return DesignationResource::make(Designation::queries()->findForTenant($id));
    }

    public function update(UpdateDesignationRequest $request, int $id, UpdateDesignation $update): DesignationResource
    {
        return DesignationResource::make($update->handle($id, $request->toDTO()));
    }

    public function destroy(Request $request, DeleteDesignation $delete): JsonResponse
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
            'message' => 'Designation deleted successfully',
        ]);
    }
}
