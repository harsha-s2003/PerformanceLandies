<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Categories') }}</h1>
        <a href="{{ route('admin.categories.create') }}" class="admin-btn">{{ __('Add category') }}</a>
    </div>

    @include('livewire.admin.partials.flash')

    <div class="overflow-hidden rounded-2xl border border-line bg-white">
        <div class="border-b border-line p-4">
            <label for="search" class="sr-only">{{ __('Search categories') }}</label>
            <input id="search" type="search" class="admin-input max-w-sm" placeholder="{{ __('Search by name') }}" wire:model.live.debounce.300ms="search">
        </div>

        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        <th class="px-5 py-3 font-medium">{{ __('Category') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Subcategories') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Products') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Order') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Status') }}</th>
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($categories as $category)
                        <tr wire:key="category-{{ $category->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($category->image)
                                        <img src="{{ asset('storage/'.$category->image) }}" alt="" class="h-10 w-10 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 rounded-lg bg-mist" aria-hidden="true"></span>
                                    @endif
                                    <div>
                                        <p class="font-medium">{{ $category->name }}</p>
                                        <p class="text-xs text-ink/55">{{ $category->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <a href="{{ route('admin.subcategories.index', ['category' => $category->id]) }}" class="admin-link">{{ __(':count · Manage', ['count' => $category->subcategories_count]) }}</a>
                            </td>
                            <td class="px-5 py-3 tabular-nums">{{ $category->products_count }}</td>
                            <td class="px-5 py-3 tabular-nums">{{ $category->sort_order }}</td>
                            <td class="px-5 py-3"><x-admin.status-toggle :active="$category->status" wire:click="toggleStatus({{ $category->id }})" /></td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-4">
                                    <a href="{{ route('admin.categories.edit', $category) }}" class="admin-link">{{ __('Edit') }}</a>
                                    <button type="button" class="admin-link-danger" wire:click="delete({{ $category->id }})" wire:confirm="{{ __('Delete this category and its subcategories?') }}">{{ __('Delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-ink/55">{{ $search !== '' ? __('No category matches your search.') : __('No categories yet. Add one before creating products.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $categories->links('livewire.admin.partials.pagination') }}
    </div>
</div>
