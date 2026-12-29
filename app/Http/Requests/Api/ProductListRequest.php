<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the public product list. Those that take several values accept
 * them separated by commas: ?category=racks,camping
 */
class ProductListRequest extends FormRequest
{
    public const SORTS = ['default', 'latest', 'price_asc', 'price_desc', 'name'];

    public const AVAILABILITY = ['in_stock', 'on_backorder', 'out_of_stock'];

    private const LISTS = ['category', 'subcategory', 'brand', 'model', 'availability'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (self::LISTS as $name) {
            if (is_string($this->input($name))) {
                $this->merge([$name => array_values(array_filter(array_map('trim', explode(',', $this->input($name))), 'strlen'))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            ...collect(self::LISTS)->flatMap(fn (string $name) => [
                $name => ['nullable', 'array', 'max:50'],
                "{$name}.*" => ['string', 'max:255', ...($name === 'availability' ? [Rule::in(self::AVAILABILITY)] : [])],
            ]),
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'featured' => ['nullable', 'boolean'],
            'on_sale' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,48'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function values(string $name): array
    {
        return $this->validated($name) ?? [];
    }
}
