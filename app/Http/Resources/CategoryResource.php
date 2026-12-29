<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\CategorySubcategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A category with its subcategories, or a subcategory: both look the same.
 *
 * @mixin Category|CategorySubcategory
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image' => $this->image ? asset('storage/'.$this->image) : null,
            'products_count' => $this->whenCounted('products'),
            'subcategories' => self::collection($this->whenLoaded('subcategories')),
        ];
    }
}
