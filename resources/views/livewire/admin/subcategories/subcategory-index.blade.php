<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Subcategories') }}</h1>
        <a href="{{ route('admin.subcategories.create', array_filter(['category' => $category])) }}" class="admin-btn">{{ __('Add subcategory') }}</a>
    </div>

    @include('livewire.admin.partials.flash')

    <div class="overflow-hidden rounded-2xl border border-line bg-white">
        <div class="flex flex-wrap gap-3 border-b border-line p-4">
            <label for="search" class="sr-only">{{ __('Search subcategories') }}</label>
            <input id="search" type="search" class="admin-input max-w-sm" placeholder="{{ __('Search by name') }}" wire:model.live.debounce.300ms="search">
            <label for="category" class="sr-only">{{ __('Parent category') }}</label>
            <select id="category" class="admin-input max-w-xs" wire:model.live="category">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        <th class="px-5 py-3 font-medium">{{ __('Subcategory') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Parent category') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Products') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Order') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Status') }}</th>
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($subcategories as $subcategory)
                        <tr wire:key="subcategory-{{ $subcategory->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($subcategory->image)
                                        <img src="{{ asset('storage/'.$subcategory->image) }}" alt="" class="h-10 w-10 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 rounded-lg bg-mist" aria-hidden="true"></span>
                                    @endif
                                    <div>
                                        <p class="font-medium">{{ $subcategory->name }}</p>
                                        <p class="text-xs text-ink/55">{{ $subcategory->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">{{ $subcategory->category?->name }}</td>
                            <td class="px-5 py-3 tabular-nums">{{ $subcategory->products_count }}</td>
                            <td class="px-5 py-3 tabular-nums">{{ $subcategory->sort_order }}</td>
                            <td class="px-5 py-3"><x-admin.status-toggle :active="$subcategory->status" wire:click="toggleStatus({{ $subcategory->id }})" /></td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-4">
                                    <a href="{{ route('admin.subcategories.edit', $subcategory) }}" class="admin-link">{{ __('Edit') }}</a>
                                    <button type="button" class="admin-link-danger" wire:click="delete({{ $subcategory->id }})" wire:confirm="{{ __('Delete this subcategory?') }}">{{ __('Delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-ink/55">{{ $search !== '' ? __('No subcategory matches your search.') : __('No subcategories yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $subcategories->links('livewire.admin.partials.pagination') }}
    </div>
</div>
