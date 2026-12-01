<?php

namespace DA\Inventory\Actions\Item;

use DA\Inventory\DTO\Item\ItemDTO;
use DA\Inventory\Models\Item;

class CreateItem
{
    public function __construct(private ItemWriter $writer) {}

    public function handle(ItemDTO $dto): Item
    {
        $userId = auth()->id();

        $item = new Item;

        $this->writer->fill($item, $dto);

        $item->created_by = $userId;
        $item->updated_by = $userId;
        $item->save();

        return Item::queries()->findForDetail($item->id);
    }
}
