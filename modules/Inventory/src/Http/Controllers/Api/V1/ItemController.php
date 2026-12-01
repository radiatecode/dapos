<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\Inventory\Actions\Item\CreateItem;
use DA\Inventory\Actions\Item\DeleteItem;
use DA\Inventory\Actions\Item\UpdateItem;
use DA\Inventory\Http\Requests\Api\V1\Item\StoreItemRequest;
use DA\Inventory\Http\Requests\Api\V1\Item\UpdateItemRequest;
use DA\Inventory\Http\Resources\Api\V1\ItemResource;
use DA\Inventory\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ItemController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = validator([
            'per_page' => $request->input('per_page', $request->input('limit', 15)),
            'name' => $request->filled('name') ? $request->input('name') : null,
            'search' => $request->filled('search') ? $request->input('search') : null,
            'category_id' => $request->filled('category_id') ? $request->input('category_id') : null,
            'brand_id' => $request->filled('brand_id') ? $request->input('brand_id') : null,
            'unit_id' => $request->filled('unit_id') ? $request->input('unit_id') : null,
        ], [
            'per_page' => ['required', 'integer', 'min:1', 'max:100'],
            'name' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        return ItemResource::collection(
            Item::queries()->paginateNewestFirst(
                (int) $filters['per_page'],
                $filters['name'] ?? null,
                $filters['search'] ?? null,
                isset($filters['category_id']) ? (int) $filters['category_id'] : null,
                isset($filters['brand_id']) ? (int) $filters['brand_id'] : null,
                isset($filters['unit_id']) ? (int) $filters['unit_id'] : null,
            ),
        );
    }

    public function store(StoreItemRequest $request, CreateItem $create): JsonResponse
    {
        $item = $create->handle($request->toDTO());

        return ItemResource::make($item)
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): ItemResource
    {
        return ItemResource::make(Item::queries()->findForDetail($id));
    }

    public function update(UpdateItemRequest $request, int $id, UpdateItem $update): ItemResource
    {
        return ItemResource::make($update->handle($id, $request->toDTO()));
    }

    public function destroy(Request $request, DeleteItem $delete): JsonResponse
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
            'message' => 'Item deleted successfully',
        ], Response::HTTP_OK);
    }
}
