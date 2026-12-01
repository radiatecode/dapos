<?php

namespace DA\Inventory\Http\Requests\Api\V1\Item;

class StoreItemRequest extends ItemRequest
{
    protected function existingItemId(): ?int
    {
        return null;
    }
}
