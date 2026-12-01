<?php

namespace DA\Inventory\Actions\Item;

use DA\Inventory\Models\Item;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DeleteItem
{
    /**
     * @param  list<int|string>  $ids
     */
    public function handle(array $ids): void
    {
        foreach ($ids as $id) {
            $item = Item::queries()->findForTenant((int) $id);

            if (! $item->authorizeAction($item, 'delete')) {
                throw ValidationException::withMessages([
                    'item' => 'You are not authorized to delete this item.',
                ]);
            }

            try {
                $item->delete();
            } catch (QueryException $exception) {
                if (! $this->isForeignKeyViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'ids' => 'This item cannot be deleted because it is used on a raw material purchase.',
                ]);
            }

            if (is_string($item->image) && $item->image !== '') {
                Storage::disk('public')->delete($item->image);
            }
        }
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000' || $driverCode === 1451 || $driverCode === 19;
    }
}
