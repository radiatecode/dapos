<?php

namespace DA\Inventory\Actions\Product;

use DA\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteProduct
{
    /**
     * @param  list<int>  $ids
     */
    public function handle(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            $products = [];

            foreach ($ids as $id) {
                $product = Product::query()->findOrFail($id);

                if (! $product->authorizeAction($product, 'delete')) {
                    throw ValidationException::withMessages([
                        'ids' => 'You are not authorized to delete this product.',
                    ]);
                }

                $reason = Product::queries()->deletionBlockReason($product);

                if ($reason !== null) {
                    throw ValidationException::withMessages([
                        'ids' => $reason,
                    ]);
                }

                $products[] = $product;
            }

            foreach ($products as $product) {
                $product->variants()->delete();
                $product->delete();
            }
        });
    }
}
