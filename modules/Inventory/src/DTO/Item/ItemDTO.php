<?php

namespace DA\Inventory\DTO\Item;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Data;

class ItemDTO extends Data
{
    public function __construct(
        public int $categoryId,
        public int $brandId,
        public int $unitId,
        public string $name,
        public ?string $slug,
        public ?string $description,
        public ?UploadedFile $image,
    ) {}
}
