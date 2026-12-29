<div class="mx-auto max-w-6xl space-y-6">
    <h1 class="font-display text-3xl font-semibold tracking-tight">{{ $labels['plural'] }}</h1>

    @include('livewire.admin.partials.flash')

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <form wire:submit="save">
            <x-admin.panel :title="$editingId ? __('Edit :type', ['type' => mb_strtolower($labels['singular'])]) : __('Add :type', ['type' => mb_strtolower($labels['singular'])])">
                <div class="grid gap-5">
                    <x-admin.field :label="__('Name')" for="name" required>
                        <input id="name" type="text" class="admin-input" wire:model.live.blur="name">
                    </x-admin.field>
                    <x-admin.field :label="__('Slug')" for="slug" required :hint="__('Made from the name. You can change it.')">
                        <input id="slug" type="text" class="admin-input" wire:model.live.blur="slug">
                    </x-admin.field>
                    <div class="flex gap-3">
                        <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save">{{ __('Save :type', ['type' => mb_strtolower($labels['singular'])]) }}</button>
                        @if ($editingId)
                            <button type="button" class="admin-btn-quiet" wire:click="cancel">{{ __('Cancel') }}</button>
                        @endif
                    </div>
                </div>
            </x-admin.panel>
        </form>

        <div class="overflow-hidden rounded-2xl border border-line bg-white lg:col-span-2">
            <div class="border-b border-line p-4">
                <label for="search" class="sr-only">{{ __('Search') }}</label>
                <input id="search" type="search" class="admin-input max-w-sm" placeholder="{{ __('Search by name') }}" wire:model.live.debounce.300ms="search">
            </div>
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[22rem] text-left text-sm">
                    <thead class="border-b border-line text-ink/55">
                        <tr>
                            <th class="px-5 py-3 font-medium">{{ $labels['singular'] }}</th>
                            <th class="px-5 py-3 font-medium">{{ __('Products') }}</th>
                            <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($terms as $term)
                            <tr wire:key="term-{{ $term->id }}" class="{{ $editingId === $term->id ? 'bg-volt-soft/50' : '' }}">
                                <td class="px-5 py-3">
                                    <p class="font-medium">{{ $term->name }}</p>
                                    <p class="text-xs text-ink/55">{{ $term->slug }}</p>
                                </td>
                                <td class="px-5 py-3 tabular-nums">{{ $term->products_count }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex justify-end gap-4">
                                        <button type="button" class="admin-link" wire:click="edit({{ $term->id }})">{{ __('Edit') }}</button>
                                        <button type="button" class="admin-link-danger" wire:click="delete({{ $term->id }})"
                                                wire:confirm="{{ $term->products_count ? trans_choice('Delete this? It will be removed from :count product.|Delete this? It will be removed from :count products.', $term->products_count) : __('Delete this?') }}">{{ __('Delete') }}</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-12 text-center text-ink/55">{{ $search !== '' ? __('Nothing matches your search.') : __('Nothing here yet. Add the first one with the form.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $terms->links('livewire.admin.partials.pagination') }}
        </div>
    </div>
</div>
