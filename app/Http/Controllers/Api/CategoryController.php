<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /**
     * Active categories with their active subcategories, in the admin's own
     * order; where that says nothing, the fullest first.
     */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection($this->categories()->get());
    }

    public function show(string $slug): CategoryResource
    {
        return new CategoryResource($this->categories()->where('slug', $slug)->firstOrFail());
    }

    /**
     * @return Builder<Category>
     */
    private function categories(): Builder
    {
        $visible = fn ($query) => $query
            ->where('status', true)
            ->withCount(['products' => fn (Builder $q) => $q->listed()])
            ->orderBy('sort_order')->orderByDesc('products_count')->orderBy('name');

        return $visible(Category::query())->with(['subcategories' => $visible]);
    }
}
