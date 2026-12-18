<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\HR\Actions\Salary\CreateSalaryPayment;
use DA\HR\Actions\Salary\DeleteSalaryPayment;
use DA\HR\Actions\Salary\RecordSalaryBulkPayment;
use DA\HR\Actions\Salary\UpdateSalaryPayment;
use DA\HR\Enums\SalaryCycle;
use DA\HR\Http\Requests\Api\V1\Salary\SalaryBulkPaymentRequest;
use DA\HR\Http\Requests\Api\V1\Salary\StoreSalaryPaymentRequest;
use DA\HR\Http\Requests\Api\V1\Salary\UpdateSalaryPaymentRequest;
use DA\HR\Http\Resources\Api\V1\SalaryPaymentResource;
use DA\HR\Models\SalaryPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SalaryPaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $cycle = SalaryCycle::tryFrom($request->string('cycle')->toString());

        return SalaryPaymentResource::collection(
            SalaryPayment::queries()->paginate(
                $request->integer('per_page', $request->integer('limit', 15)),
                $request->filled('user_id') ? $request->integer('user_id') : null,
                $cycle,
                $request->string('period_from')->toString() ?: null,
                $request->string('period_to')->toString() ?: null,
            ),
        );
    }

    public function store(StoreSalaryPaymentRequest $request, CreateSalaryPayment $create): JsonResponse
    {
        $payment = $create->handle($request->toDTO());

        return SalaryPaymentResource::make($payment)
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): SalaryPaymentResource
    {
        return SalaryPaymentResource::make(SalaryPayment::queries()->findForTenant($id));
    }

    public function update(UpdateSalaryPaymentRequest $request, int $id, UpdateSalaryPayment $update): SalaryPaymentResource
    {
        return SalaryPaymentResource::make($update->handle($id, $request->toDTO()));
    }

    public function bulkPreview(SalaryBulkPaymentRequest $request, RecordSalaryBulkPayment $bulk): JsonResponse
    {
        return response()->json([
            'data' => $bulk->preview($request->toDTO()),
        ]);
    }

    public function bulkStore(SalaryBulkPaymentRequest $request, RecordSalaryBulkPayment $bulk): JsonResponse
    {
        $result = $bulk->handle($request->toDTO());

        return response()->json([
            'data' => [
                'period' => $result['period'],
                'created' => SalaryPaymentResource::collection($result['created']),
            ],
        ], Response::HTTP_CREATED);
    }

    public function destroy(Request $request, DeleteSalaryPayment $delete): JsonResponse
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
            'message' => 'Salary payment deleted successfully',
        ]);
    }
}
