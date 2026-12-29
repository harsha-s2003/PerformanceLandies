<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProductListRequest;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\Storefront;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(private Storefront $storefront) {}

    public function index(ProductListRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection(
            $this->storefront->products($request)
                ->with(Storefront::CARD)
                ->paginate((int) ($request->validated('per_page') ?? 12))
                ->withQueryString()
        );
    }

    public function filters(ProductListRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->storefront->filters($request)]);
    }

    /**
     * @param  string  $product  slug, or else id
     */
    public function show(string $product): ProductDetailResource
    {
        $found = Product::query()->available()->where('slug', $product)->first()
            ?? Product::query()->available()->whereKey(ctype_digit($product) ? (int) $product : 0)->firstOrFail();

        $found->load([...Storefront::CARD, 'subcategories.category', 'brands', 'tags', 'productAttributes', 'inventories']);

        return (new ProductDetailResource($found))->additional([
            'related' => ProductResource::collection($this->storefront->related($found)),
        ]);
    }
}
