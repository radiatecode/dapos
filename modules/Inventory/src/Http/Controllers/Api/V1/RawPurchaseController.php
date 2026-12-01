<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\Inventory\Actions\RawPurchase\CreateRawPurchase;
use DA\Inventory\Actions\RawPurchase\DeleteRawPurchase;
use DA\Inventory\Actions\RawPurchase\RecordRawPurchasePayment;
use DA\Inventory\Actions\RawPurchase\UpdateRawPurchase;
use DA\Inventory\Actions\RawPurchase\UpdateRawPurchaseStatus;
use DA\Inventory\Enums\RawPurchasePaymentStatus;
use DA\Inventory\Enums\RawPurchaseStatus;
use DA\Inventory\Http\Requests\Api\V1\RawPurchase\StoreRawPurchasePaymentRequest;
use DA\Inventory\Http\Requests\Api\V1\RawPurchase\StoreRawPurchaseRequest;
use DA\Inventory\Http\Requests\Api\V1\RawPurchase\UpdateRawPurchaseRequest;
use DA\Inventory\Http\Requests\Api\V1\RawPurchase\UpdateRawPurchaseStatusRequest;
use DA\Inventory\Http\Resources\Api\V1\RawPurchaseResource;
use DA\Inventory\Models\RawPurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class RawPurchaseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = validator([
            'per_page' => $request->input('per_page', $request->input('limit', 15)),
            'status' => $request->filled('status') ? $request->input('status') : null,
            'payment_status' => $request->filled('payment_status') ? $request->input('payment_status') : null,
            'supplier_id' => $request->filled('supplier_id') ? $request->input('supplier_id') : null,
            'search' => $request->filled('search') ? $request->input('search') : null,
            'date_from' => $request->filled('date_from') ? $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? $request->input('date_to') : null,
        ], [
            'per_page' => ['required', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::enum(RawPurchaseStatus::class)],
            'payment_status' => ['nullable', Rule::enum(RawPurchasePaymentStatus::class)],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', Rule::when($request->filled('date_from'), ['after_or_equal:date_from'])],
        ])->validate();

        return RawPurchaseResource::collection(
            RawPurchase::queries()->paginateNewestFirst(
                (int) $filters['per_page'],
                isset($filters['status']) ? RawPurchaseStatus::from($filters['status']) : null,
                isset($filters['payment_status']) ? RawPurchasePaymentStatus::from($filters['payment_status']) : null,
                isset($filters['supplier_id']) ? (int) $filters['supplier_id'] : null,
                $filters['search'] ?? null,
                $filters['date_from'] ?? null,
                $filters['date_to'] ?? null,
            ),
        );
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => RawPurchase::queries()->summary(),
        ]);
    }

    public function store(StoreRawPurchaseRequest $request, CreateRawPurchase $create): JsonResponse
    {
        $purchase = $create->handle($request->toDTO());

        return RawPurchaseResource::make($purchase)
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): RawPurchaseResource
    {
        return RawPurchaseResource::make(RawPurchase::queries()->findForDetail($id));
    }

    public function update(UpdateRawPurchaseRequest $request, int $id, UpdateRawPurchase $update): RawPurchaseResource
    {
        return RawPurchaseResource::make($update->handle($id, $request->toDTO()));
    }

    public function updateStatus(UpdateRawPurchaseStatusRequest $request, int $id, UpdateRawPurchaseStatus $updateStatus): RawPurchaseResource
    {
        return RawPurchaseResource::make($updateStatus->handle($id, $request->status()));
    }

    public function storePayment(StoreRawPurchasePaymentRequest $request, int $id, RecordRawPurchasePayment $record): JsonResponse
    {
        $purchase = $record->handle($id, $request->toDTO());

        return RawPurchaseResource::make($purchase)
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Request $request, DeleteRawPurchase $delete): JsonResponse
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
            'message' => 'Raw purchase deleted successfully',
        ], Response::HTTP_OK);
    }
}
