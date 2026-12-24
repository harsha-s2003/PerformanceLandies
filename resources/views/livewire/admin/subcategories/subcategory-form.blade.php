<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <a href="{{ route('admin.subcategories.index', $category) }}" class="admin-link">&larr; {{ __('Subcategories of :name', ['name' => $category->name]) }}</a>
        <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $subcategory ? __('Edit subcategory') : __('New subcategory') }}</h1>
    </div>

    <form wire:submit="save" class="space-y-6">
        @include('livewire.admin.partials.category-fields')

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.subcategories.index', $category) }}" class="admin-btn-quiet">{{ __('Cancel') }}</a>
            <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save, image">{{ __('Save subcategory') }}</button>
        </div>
    </form>
</div>
