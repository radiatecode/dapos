<?php

namespace DA\Inventory\Http\Requests\Api\V1\Item;

class UpdateItemRequest extends ItemRequest
{
    protected function existingItemId(): ?int
    {
        $id = $this->route('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
