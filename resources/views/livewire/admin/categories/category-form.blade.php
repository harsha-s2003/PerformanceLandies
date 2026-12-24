<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <a href="{{ route('admin.categories.index') }}" class="admin-link">&larr; {{ __('Categories') }}</a>
        <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $category ? __('Edit category') : __('New category') }}</h1>
    </div>

    <form wire:submit="save" class="space-y-6">
        @include('livewire.admin.partials.category-fields')

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.categories.index') }}" class="admin-btn-quiet">{{ __('Cancel') }}</a>
            <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save, image">{{ __('Save category') }}</button>
        </div>
    </form>
</div>
