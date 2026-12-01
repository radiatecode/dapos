<?php

namespace DA\Inventory\Models\Queries;

use DA\Inventory\Models\Item;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ItemQueries extends BaseQueries
{
    /**
     * @return LengthAwarePaginator<int, Item>
     */
    public function paginateNewestFirst(
        int $perPage = 15,
        ?string $name = null,
        ?string $search = null,
        ?int $categoryId = null,
        ?int $brandId = null,
        ?int $unitId = null,
    ): LengthAwarePaginator {
        return $this->filtered($name, $search, $categoryId, $brandId, $unitId)
            ->with(['category', 'brand', 'unit'])
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForDetail(int $id): Item
    {
        /** @var Item $item */
        $item = $this->forAuthenticatedTenant()
            ->with(['category', 'brand', 'unit'])
            ->findOrFail($id);

        return $item;
    }

    public function findForTenant(int $id): Item
    {
        /** @var Item $item */
        $item = $this->forAuthenticatedTenant()->findOrFail($id);

        return $item;
    }

    public function select2(?string $search = null): Builder
    {
        $searchTerm = trim((string) $search);

        return $this->forAuthenticatedTenant()
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $query->where(function (Builder $query) use ($searchTerm): void {
                    $query->where('name', 'like', '%'.$this->containsPattern($searchTerm).'%')
                        ->orWhere('slug', 'like', '%'.$this->containsPattern($searchTerm).'%');
                });
            })
            ->orderBy('name');
    }

    /**
     * @return Builder<Item>
     */
    private function filtered(
        ?string $name,
        ?string $search,
        ?int $categoryId,
        ?int $brandId,
        ?int $unitId,
    ): Builder {
        $nameTerm = trim((string) $name);
        $searchTerm = trim((string) $search);

        return $this->forAuthenticatedTenant()
            ->when($nameTerm !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$this->containsPattern($nameTerm).'%'))
            ->when($categoryId !== null, fn (Builder $query) => $query->where('category_id', $categoryId))
            ->when($brandId !== null, fn (Builder $query) => $query->where('brand_id', $brandId))
            ->when($unitId !== null, fn (Builder $query) => $query->where('unit_id', $unitId))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $query->where(function (Builder $inner) use ($searchTerm): void {
                    $inner->where('name', 'like', '%'.$this->containsPattern($searchTerm).'%')
                        ->orWhere('slug', 'like', '%'.$this->containsPattern($searchTerm).'%');
                });
            });
    }

    private function containsPattern(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }

    /**
     * @return Builder<Item>
     */
    private function forAuthenticatedTenant(): Builder
    {
        return $this->eloquentBuilder()
            ->where('tenant_id', auth()->user()->tenant_id);
    }
}
