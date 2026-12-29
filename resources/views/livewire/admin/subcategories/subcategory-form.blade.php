<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <a href="{{ route('admin.subcategories.index', array_filter(['category' => $category_id])) }}" class="admin-link">&larr; {{ __('Subcategories') }}</a>
        <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $subcategory ? __('Edit subcategory') : __('New subcategory') }}</h1>
    </div>

    <form wire:submit="save" class="space-y-6">
        <x-admin.panel :title="__('Parent category')">
            <x-admin.field :label="__('Parent category')" for="category_id" required class="sm:w-1/2">
                <select id="category_id" class="admin-input" wire:model.live="category_id">
                    <option value="">{{ __('Choose a category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}{{ $category->status ? '' : ' ('.__('inactive').')' }}</option>
                    @endforeach
                </select>
            </x-admin.field>
        </x-admin.panel>

        @include('livewire.admin.partials.category-fields')

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.subcategories.index', array_filter(['category' => $category_id])) }}" class="admin-btn-quiet">{{ __('Cancel') }}</a>
            <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save, image">{{ __('Save subcategory') }}</button>
        </div>
    </form>
</div>
