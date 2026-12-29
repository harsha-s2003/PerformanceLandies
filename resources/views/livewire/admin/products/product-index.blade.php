@php use App\Support\Money; @endphp

<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Products') }}</h1>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('admin.products.import') }}" class="admin-btn-quiet">{{ __('Import') }}</a>
            <a href="{{ route('admin.products.export', array_filter(['category' => $category, 'brand' => $brand, 'type' => $type, 'status' => $status])) }}" class="admin-btn-quiet">{{ __('Export') }}</a>
            <a href="{{ route('admin.products.create') }}" class="admin-btn">{{ __('Add product') }}</a>
        </div>
    </div>

    @include('livewire.admin.partials.flash')

    <div class="overflow-hidden rounded-2xl border border-line bg-white">
        <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3 xl:grid-cols-6">
            <div>
                <label for="search" class="sr-only">{{ __('Search products') }}</label>
                <input id="search" type="search" class="admin-input" placeholder="{{ __('Name, SKU, GTIN, MPN') }}" wire:model.live.debounce.300ms="search">
            </div>
            <div>
                <label for="category" class="sr-only">{{ __('Category') }}</label>
                <select id="category" class="admin-input" wire:model.live="category">
                    <option value="">{{ __('All categories') }}</option>
                    <option value="none">{{ __('No category') }}</option>
                    @foreach ($categories as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="brand" class="sr-only">{{ __('Brand') }}</label>
                <select id="brand" class="admin-input" wire:model.live="brand">
                    <option value="">{{ __('All brands') }}</option>
                    @foreach ($brands as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="type" class="sr-only">{{ __('Type') }}</label>
                <select id="type" class="admin-input" wire:model.live="type">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($types as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="stock" class="sr-only">{{ __('Stock') }}</label>
                <select id="stock" class="admin-input" wire:model.live="stock">
                    <option value="">{{ __('Any stock') }}</option>
                    <option value="in_stock">{{ __('In stock') }}</option>
                    <option value="low">{{ __('Low stock') }}</option>
                    <option value="out_of_stock">{{ __('Out of stock') }}</option>
                </select>
            </div>
            <div>
                <label for="status" class="sr-only">{{ __('Status') }}</label>
                <select id="status" class="admin-input" wire:model.live="status">
                    <option value="">{{ __('Any status') }}</option>
                    <option value="published">{{ __('Published') }}</option>
                    <option value="draft">{{ __('Not published') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="inactive">{{ __('Inactive') }}</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3 text-sm">
            <label for="bulkAction" class="sr-only">{{ __('Action for ticked products') }}</label>
            <select id="bulkAction" class="admin-input !w-52" wire:model="bulkAction">
                <option value="">{{ __('With ticked products…') }}</option>
                <option value="publish">{{ __('Publish') }}</option>
                <option value="unpublish">{{ __('Unpublish') }}</option>
                <option value="activate">{{ __('Activate') }}</option>
                <option value="deactivate">{{ __('Deactivate') }}</option>
                <option value="export">{{ __('Export to Excel') }}</option>
                <option value="delete">{{ __('Delete') }}</option>
            </select>
            <button type="button" class="admin-btn-quiet" x-on:click="if ($wire.bulkAction !== 'delete' || confirm({{ Js::from(__('Delete all ticked products?')) }})) $wire.applyBulkAction()">{{ __('Apply') }}</button>
            <span class="text-ink/55" x-text="$wire.selected.length + ' ' + {{ Js::from(__('ticked')) }}"></span>
            @if ($filtered)
                <button type="button" class="admin-link ml-auto" wire:click="clearFilters">{{ __('Clear filters') }}</button>
            @endif
        </div>

        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[64rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        <th class="py-3 pl-5">
                            <input type="checkbox" class="admin-check" aria-label="{{ __('Tick all on this page') }}"
                                   x-data="{ ids: [] }" x-init="ids = {{ Js::from($products->map(fn ($p) => (string) $p->id)) }}" wire:key="all-{{ $products->pluck('id')->join('-') }}"
                                   x-bind:checked="ids.length > 0 && ids.every((id) => $wire.selected.includes(id))"
                                   x-on:change="$wire.selected = $el.checked ? ids : []">
                        </th>
                        @foreach ([__('Product'), __('Category'), __('Price'), __('Sale price'), __('Stock'), __('Type'), __('Status'), __('Created')] as $heading)
                            <th class="px-3 py-3 font-medium">{{ $heading }}</th>
                        @endforeach
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            <td class="py-3 pl-5"><input type="checkbox" class="admin-check" value="{{ $product->id }}" wire:model="selected" aria-label="{{ __('Tick :name', ['name' => $product->name]) }}"></td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($product->primaryImage?->url())
                                        <img src="{{ $product->primaryImage->url() }}" alt="{{ $product->primaryImage->alt_text }}" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 shrink-0 rounded-lg bg-mist" aria-hidden="true"></span>
                                    @endif
                                    <div>
                                        <p class="font-medium">{{ $product->name }}@if ($product->is_featured) <span class="ml-1 rounded bg-volt-soft px-1.5 py-0.5 text-xs text-volt">{{ __('Featured') }}</span>@endif</p>
                                        <p class="text-xs text-ink/55">{{ $product->sku ?? __('No SKU') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="max-w-[12rem] px-3 py-3">
                                {{ $product->categories->take(2)->pluck('name')->join(', ') ?: '—' }}@if ($product->categories->count() > 2) <span class="text-ink/55">+{{ $product->categories->count() - 2 }}</span>@endif
                                @if ($product->subcategories->isNotEmpty())
                                    <span class="block text-xs text-ink/55">{{ $product->subcategories->take(2)->pluck('name')->join(', ') }}@if ($product->subcategories->count() > 2) +{{ $product->subcategories->count() - 2 }}@endif</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 tabular-nums">{{ Money::format($product->regular_price) }}</td>
                            <td class="px-3 py-3 tabular-nums">{{ Money::format($product->sale_price) }}</td>
                            <td class="px-3 py-3">
                                <x-admin.stock-badge :inventory="$product->inventory" />
                                @if ($product->inventory?->manage_stock)
                                    <span class="mt-1 block text-xs text-ink/55">{{ trans_choice(':count piece|:count pieces', $product->inventory->stock_quantity) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                {{ $product->product_type->label() }}
                                @if ($product->variants_count)
                                    <span class="block text-xs text-ink/55">{{ trans_choice(':count variant|:count variants', $product->variants_count) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <x-admin.status-toggle :active="$product->status" wire:click="toggleStatus({{ $product->id }})" />
                                <span class="mt-1 block text-xs text-ink/55">{{ $product->published ? __('Published') : __('Not published') }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-ink/70">{{ $product->created_at?->format('d M Y') }}</td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-4">
                                    <a href="{{ route('admin.products.show', $product) }}" class="admin-link">{{ __('View') }}</a>
                                    <a href="{{ route('admin.products.edit', $product) }}" class="admin-link">{{ __('Edit') }}</a>
                                    <button type="button" class="admin-link-danger" wire:click="delete({{ $product->id }})" wire:confirm="{{ __('Delete this product?') }}">{{ __('Delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-5 py-12 text-center text-ink/55">{{ $filtered ? __('No product matches your search or filters.') : __('No products yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $products->links('livewire.admin.partials.pagination') }}
    </div>
</div>
