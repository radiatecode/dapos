<?php

namespace DA\Inventory\Http\Requests\Api\V1\Item;

use DA\Inventory\DTO\Item\ItemDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

abstract class ItemRequest extends FormRequest
{
    abstract protected function existingItemId(): ?int;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = auth()->user()->tenant_id;

        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'brand_id' => [
                'required',
                'integer',
                Rule::exists('brands', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('items', 'slug')
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId))
                    ->ignore($this->existingItemId()),
            ],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The name field is required.',
            'slug.unique' => 'The slug has already been taken.',
            'category_id.required' => 'The category field is required.',
            'category_id.exists' => 'The selected category is invalid.',
            'brand_id.required' => 'The brand field is required.',
            'brand_id.exists' => 'The selected brand is invalid.',
            'unit_id.required' => 'The unit field is required.',
            'unit_id.exists' => 'The selected unit is invalid.',
            'image.image' => 'The image must be an image.',
            'image.mimes' => 'The image must be a file of type: jpg, jpeg, png, webp.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (! $this->filled('slug') && is_string($this->input('name')) && trim($this->input('name')) !== '') {
            $merge['slug'] = Str::slug($this->input('name'));
        }

        if ($this->has('name') && is_string($this->input('name'))) {
            $merge['name'] = trim($this->string('name')->toString());
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $description = trim($this->string('description')->toString());
            $merge['description'] = $description === '' ? null : $description;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function toDTO(): ItemDTO
    {
        $data = $this->validated();
        $image = $this->file('image');

        return new ItemDTO(
            categoryId: (int) $data['category_id'],
            brandId: (int) $data['brand_id'],
            unitId: (int) $data['unit_id'],
            name: $data['name'],
            slug: isset($data['slug']) && $data['slug'] !== '' ? $data['slug'] : null,
            description: $data['description'] ?? null,
            image: $image instanceof UploadedFile ? $image : null,
        );
    }
}
