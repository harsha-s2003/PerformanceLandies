<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Products') }}</h1>
        <a href="{{ route('admin.products.create') }}" class="admin-btn">{{ __('Add product') }}</a>
    </div>

    @include('livewire.admin.partials.flash')

    <div class="overflow-hidden rounded-2xl border border-line bg-white">
        <div class="border-b border-line p-4">
            <label for="search" class="sr-only">{{ __('Search products') }}</label>
            <input id="search" type="search" class="admin-input max-w-sm" placeholder="{{ __('Search by name or SKU') }}" wire:model.live.debounce.300ms="search">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        <th class="px-5 py-3 font-medium">{{ __('Product') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Category') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Type') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Price') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Status') }}</th>
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($product->primaryImage)
                                        <img src="{{ asset('storage/'.$product->primaryImage->image) }}" alt="{{ $product->primaryImage->alt_text }}" class="h-10 w-10 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 rounded-lg bg-mist" aria-hidden="true"></span>
                                    @endif
                                    <div>
                                        <p class="font-medium">{{ $product->name }}@if ($product->is_featured) <span class="ml-1 rounded bg-volt-soft px-1.5 py-0.5 text-xs text-volt">{{ __('Featured') }}</span>@endif</p>
                                        <p class="text-xs text-ink/55">{{ $product->sku }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                {{ $product->category?->name }}
                                @if ($product->subcategory)
                                    <span class="block text-xs text-ink/55">{{ $product->subcategory->name }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                {{ $product->product_type->label() }}
                                @if ($product->variants_count)
                                    <span class="block text-xs text-ink/55">{{ trans_choice(':count variant|:count variants', $product->variants_count) }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 tabular-nums">
                                @if ($product->sale_price !== null)
                                    ₹{{ number_format($product->sale_price, 2) }}
                                    <span class="block text-xs text-ink/55 line-through">₹{{ number_format($product->regular_price, 2) }}</span>
                                @else
                                    ₹{{ number_format($product->regular_price, 2) }}
                                @endif
                            </td>
                            <td class="px-5 py-3"><x-admin.status-toggle :active="$product->status" wire:click="toggleStatus({{ $product->id }})" /></td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-4">
                                    <a href="{{ route('admin.products.edit', $product) }}" class="admin-link">{{ __('Edit') }}</a>
                                    <button type="button" class="admin-link-danger" wire:click="delete({{ $product->id }})" wire:confirm="{{ __('Delete this product?') }}">{{ __('Delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-ink/55">{{ $search !== '' ? __('No product matches your search.') : __('No products yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $products->links('livewire.admin.partials.pagination') }}
    </div>
</div>
