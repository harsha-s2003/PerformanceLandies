<div class="mx-auto max-w-6xl space-y-6">
    <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Inventory') }}</h1>

    @include('livewire.admin.partials.flash')

    <div class="overflow-hidden rounded-2xl border border-line bg-white">
        <div class="flex flex-wrap gap-3 border-b border-line p-4">
            <label for="search" class="sr-only">{{ __('Search inventory') }}</label>
            <input id="search" type="search" class="admin-input max-w-sm" placeholder="{{ __('Search by name or SKU') }}" wire:model.live.debounce.300ms="search">
            <label for="stock" class="sr-only">{{ __('Stock') }}</label>
            <select id="stock" class="admin-input max-w-[12rem]" wire:model.live="stock">
                <option value="">{{ __('Any stock') }}</option>
                <option value="in_stock">{{ __('In stock') }}</option>
                <option value="low">{{ __('Low stock') }}</option>
                <option value="out_of_stock">{{ __('Out of stock') }}</option>
            </select>
        </div>

        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        @foreach ([__('Product'), __('Quantity'), __('Low stock amount'), __('Backorders'), __('Status')] as $heading)
                            <th class="px-5 py-3 font-medium">{{ $heading }}</th>
                        @endforeach
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($inventories as $inventory)
                        <tr wire:key="inventory-{{ $inventory->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($inventory->product->primaryImage?->url())
                                        <img src="{{ $inventory->product->primaryImage->url() }}" alt="" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 shrink-0 rounded-lg bg-mist" aria-hidden="true"></span>
                                    @endif
                                    <div>
                                        <a href="{{ route('admin.products.show', $inventory->product) }}" class="font-medium hover:underline">{{ $inventory->product->name }}</a>
                                        <p class="text-xs text-ink/55">{{ $inventory->variant ? $inventory->variant->variant_name.' · '.$inventory->variant->sku : ($inventory->product->sku ?? __('No SKU')) }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 tabular-nums">{{ $inventory->manage_stock ? $inventory->stock_quantity : __('Not counted') }}</td>
                            <td class="px-5 py-3 tabular-nums">{{ $inventory->low_stock_threshold ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $inventory->backorders_allowed ? __('Allowed') : __('No') }}</td>
                            <td class="px-5 py-3"><x-admin.stock-badge :inventory="$inventory" /></td>
                            <td class="px-5 py-3 text-right">
                                @if ($editingId !== $inventory->id)
                                    <button type="button" class="admin-link" wire:click="edit({{ $inventory->id }})">{{ __('Edit stock') }}</button>
                                @endif
                            </td>
                        </tr>
                        @if ($editingId === $inventory->id)
                            <tr wire:key="inventory-edit-{{ $inventory->id }}" class="bg-mist/60">
                                <td colspan="6" class="px-5 py-5">
                                    <form wire:submit="save" class="grid max-w-3xl gap-5 sm:grid-cols-3">
                                        <div class="flex flex-wrap gap-6 sm:col-span-3">
                                            <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model.live="manage_stock"> {{ __('Count stock for this product') }}</label>
                                            <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="backorders_allowed"> {{ __('Allow backorders') }}</label>
                                        </div>
                                        <x-admin.field :label="__('Stock quantity')" for="stock_quantity" :required="$manage_stock">
                                            <input id="stock_quantity" type="number" step="1" min="0" class="admin-input" wire:model="stock_quantity" @disabled(! $manage_stock)>
                                        </x-admin.field>
                                        <x-admin.field :label="__('Low stock amount')" for="low_stock_threshold">
                                            <input id="low_stock_threshold" type="number" step="1" min="0" class="admin-input" wire:model="low_stock_threshold" @disabled(! $manage_stock)>
                                        </x-admin.field>
                                        <x-admin.field :label="__('Stock status')" for="stock_status" :hint="$manage_stock ? __('Set from the quantity when you save.') : null">
                                            <select id="stock_status" class="admin-input" wire:model="stock_status" @disabled($manage_stock)>
                                                @foreach (App\Enums\StockStatus::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                                            </select>
                                        </x-admin.field>
                                        <div class="flex gap-3 sm:col-span-3">
                                            <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save">{{ __('Save stock') }}</button>
                                            <button type="button" class="admin-btn-quiet" wire:click="cancel">{{ __('Cancel') }}</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-ink/55">{{ $search !== '' || $stock !== '' ? __('Nothing matches your search or filter.') : __('No products yet. Stock appears here when you add one.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $inventories->links('livewire.admin.partials.pagination') }}
    </div>
</div>
