@php
    use App\Livewire\Admin\Products\ProductForm;
    use App\Support\Money;

    $inventory = $product->inventory;
    $yesNo = fn (?bool $value) => $value ? __('Yes') : __('No');
    $number = fn ($value, string $unit) => $value === null ? null : rtrim(rtrim($value, '0'), '.')." $unit";

    $groups = [
        __('Basic information') => [
            __('SKU') => $product->sku, __('GTIN, UPC or EAN') => $product->gtin, __('MPN') => $product->mpn,
            __('Slug') => $product->slug, __('Type') => $product->product_type->label(),
            __('Published') => $yesNo($product->published), __('Active') => $yesNo($product->status),
            __('Featured') => $yesNo($product->is_featured), __('Virtual') => $yesNo($product->is_virtual),
            __('Show in') => __(ProductForm::VISIBILITIES[$product->catalog_visibility] ?? $product->catalog_visibility),
            __('Reviews allowed') => $yesNo($product->allow_customer_reviews),
            __('WooCommerce ID') => $product->source_wc_id,
            __('Created') => $product->created_at?->format('d M Y, H:i'), __('Updated') => $product->updated_at?->format('d M Y, H:i'),
        ],
        __('Price and tax') => [
            __('Regular price') => $product->regular_price === null ? null : Money::format($product->regular_price),
            __('Sale price') => $product->sale_price === null ? null : Money::format($product->sale_price),
            __('Sale starts') => $product->sale_price_starts_at?->format('d M Y, H:i'),
            __('Sale ends') => $product->sale_price_ends_at?->format('d M Y, H:i'),
            __('Cost price') => $product->cost_price === null ? null : Money::format($product->cost_price),
            __('Tax status') => __(ProductForm::TAX_STATUSES[$product->tax_status] ?? $product->tax_status),
            __('Tax class') => $product->tax_class,
        ],
        __('Inventory') => [
            __('Stock status') => $inventory?->stock_status->label(), __('Stock counted') => $yesNo($inventory?->manage_stock),
            __('Quantity') => $inventory?->stock_quantity, __('Low stock amount') => $inventory?->low_stock_threshold,
            __('Backorders') => $yesNo($inventory?->backorders_allowed), __('Only one per order') => $yesNo($inventory?->sold_individually),
        ],
        __('Shipping') => [
            __('Weight') => $number($product->weight, 'kg'), __('Length') => $number($product->length, 'cm'),
            __('Width') => $number($product->width, 'cm'), __('Height') => $number($product->height, 'cm'),
            __('Shipping class') => $product->shipping_class, __('Commodity code') => $product->commodity_code,
            __('Country of origin') => $product->country_of_origin, __('Customs description') => $product->customs_description,
        ],
        __('SEO') => [
            __('Meta title') => $product->meta_title, __('Meta description') => $product->meta_description, __('Meta keywords') => $product->meta_keywords,
        ],
    ];
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <a href="{{ route('admin.products.index') }}" class="admin-link">&larr; {{ __('Products') }}</a>
            <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $product->name }}</h1>
        </div>
        <a href="{{ route('admin.products.edit', $product) }}" class="admin-btn">{{ __('Edit product') }}</a>
    </div>

    @if ($product->images->isNotEmpty())
        <ul class="flex gap-4 overflow-x-auto pb-1">
            @foreach ($product->images as $image)
                <li class="shrink-0">
                    @if ($image->url())
                        <img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" class="h-40 w-40 rounded-xl border object-cover {{ $image->is_primary ? 'border-volt ring-1 ring-volt' : 'border-line' }}">
                    @else
                        <p class="grid h-40 w-40 place-items-center rounded-xl border border-line bg-white p-3 text-center text-xs text-ink/55" title="{{ $image->original_url }}">{{ __('Picture not downloaded yet') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <x-admin.panel :title="__('Categories, brand and tags')">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-ink/55">{{ __('Categories') }}</dt>
                <dd class="mt-1 font-medium">
                    @forelse ($product->categories as $category)
                        <span class="block">{{ $category->name }}@foreach ($product->subcategories->where('category_id', $category->id) as $subcategory)<span class="block pl-4 font-normal text-ink/70">{{ $subcategory->name }}</span>@endforeach</span>
                    @empty — @endforelse
                </dd>
            </div>
            <div class="space-y-4">
                <div><dt class="text-ink/55">{{ __('Brand') }}</dt><dd class="mt-1 font-medium">{{ $product->brands->pluck('name')->join(', ') ?: '—' }}</dd></div>
                <div><dt class="text-ink/55">{{ __('Tags') }}</dt><dd class="mt-1 font-medium">{{ $product->tags->pluck('name')->join(', ') ?: '—' }}</dd></div>
            </div>
        </dl>
    </x-admin.panel>

    @if ($product->variants->isNotEmpty())
        <x-admin.panel :title="__('Variants')">
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[40rem] text-left text-sm">
                    <thead class="border-b border-line text-ink/55"><tr>
                        @foreach ([__('Name'), __('SKU'), __('Options'), __('Price'), __('Sale price'), __('Status')] as $heading)<th class="py-2 pr-4 font-medium">{{ $heading }}</th>@endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($product->variants as $variant)
                            <tr>
                                <td class="py-2 pr-4 font-medium">{{ $variant->variant_name }}</td>
                                <td class="py-2 pr-4">{{ $variant->sku }}</td>
                                <td class="py-2 pr-4">{{ collect($variant->options())->map(fn ($value, $name) => $name.': '.(is_array($value) ? implode(', ', $value) : $value))->join(', ') ?: '—' }}</td>
                                <td class="py-2 pr-4 tabular-nums">{{ Money::format($variant->regular_price ?? $product->regular_price) }}</td>
                                <td class="py-2 pr-4 tabular-nums">{{ Money::format($variant->sale_price) }}</td>
                                <td class="py-2 pr-4">{{ $variant->status ? __('Active') : __('Inactive') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>
    @endif

    @if ($product->productAttributes->isNotEmpty())
        <x-admin.panel :title="__('Attributes')">
            <dl class="divide-y divide-line text-sm">
                @foreach ($product->productAttributes as $attribute)
                    <div class="grid gap-1 py-3 first:pt-0 sm:grid-cols-[12rem_1fr]">
                        <dt class="text-ink/55">{{ $attribute->attribute_name }}@unless ($attribute->is_visible) ({{ __('hidden') }})@endunless</dt>
                        <dd class="font-medium">{{ implode(', ', $attribute->attribute_values ?? []) ?: '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-admin.panel>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-2">
        @foreach ($groups as $title => $rows)
            <x-admin.panel :title="$title">
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    @foreach ($rows as $label => $value)
                        <div class="min-w-0"><dt class="text-ink/55">{{ $label }}</dt><dd class="mt-0.5 break-words font-medium">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-admin.panel>
        @endforeach
    </div>

    {{-- Shown as text: a description can contain any HTML. --}}
    @foreach ([__('Short description') => $product->short_description, __('Full description') => $product->description] as $title => $text)
        @if ($text)
            <x-admin.panel :title="$title"><p class="whitespace-pre-line break-words text-sm leading-relaxed">{{ $text }}</p></x-admin.panel>
        @endif
    @endforeach
</div>
