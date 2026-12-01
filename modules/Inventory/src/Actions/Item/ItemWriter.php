<?php

namespace DA\Inventory\Actions\Item;

use DA\Inventory\DTO\Item\ItemDTO;
use DA\Inventory\Models\Item;
use Illuminate\Support\Facades\Storage;

class ItemWriter
{
    public function fill(Item $item, ItemDTO $dto): void
    {
        $item->tenant_id = auth()->user()->tenant_id;
        $item->category_id = $dto->categoryId;
        $item->brand_id = $dto->brandId;
        $item->unit_id = $dto->unitId;
        $item->name = $dto->name;
        $item->slug = $dto->slug !== null && $dto->slug !== ''
            ? $dto->slug
            : Item::queries()->uniqueSlugFrom($dto->name, 'item', $item->exists ? $item->id : null);
        $item->description = $dto->description;

        if ($dto->image !== null) {
            if (is_string($item->image) && $item->image !== '') {
                Storage::disk('public')->delete($item->image);
            }

            $item->image = $dto->image->store('catalog/items', 'public');
        }
    }
}
