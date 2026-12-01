<?php

namespace DA\Inventory\Actions\Item;

use DA\Inventory\DTO\Item\ItemDTO;
use DA\Inventory\Models\Item;
use Illuminate\Validation\ValidationException;

class UpdateItem
{
    public function __construct(private ItemWriter $writer) {}

    public function handle(int $id, ItemDTO $dto): Item
    {
        $item = Item::queries()->findForTenant($id);

        if (! $item->authorizeAction($item, 'update')) {
            throw ValidationException::withMessages([
                'item' => 'You are not authorized to update this item.',
            ]);
        }

        $this->writer->fill($item, $dto);

        $item->updated_by = auth()->id();
        $item->save();

        return Item::queries()->findForDetail($item->id);
    }
}
