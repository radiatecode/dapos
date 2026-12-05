<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\Inventory\Actions\Product\DeleteProduct;
use DA\Inventory\Http\Resources\Api\V1\ProductResource;
use DA\Inventory\Models\Product;
use DA\Inventory\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoints added for the mobile app. They sit beside the existing product
 * routes and do not change them.
 */
class MobileProductController extends Controller
{
    public function destroy(Request $request, DeleteProduct $delete): JsonResponse
    {
        if ($request->input('action') !== 'delete') {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid action',
            ], Response::HTTP_BAD_REQUEST);
        }

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $delete->handle($validated['ids']);

        return response()->json([
            'status' => 'success',
            'message' => 'Product deleted successfully',
        ]);
    }

    /**
     * Exact barcode or SKU lookup. An inactive product is still returned so
     * the catalogue can open it; the caller reads `is_active`.
     */
    public function showByBarcode(Request $request, string $code): JsonResponse
    {
        $variant = ProductVariant::queries()->findByExactCode($code);

        if (! $variant instanceof ProductVariant) {
            abort(404);
        }

        $storeId = $request->filled('store_id') ? $request->integer('store_id') : null;
        $product = Product::queries()->findForDetail($variant->product_id, $storeId);

        return response()->json([
            'data' => [
                'matched_variant_id' => $variant->id,
                'product' => ProductResource::make($product)->resolve(),
            ],
        ]);
    }
}
