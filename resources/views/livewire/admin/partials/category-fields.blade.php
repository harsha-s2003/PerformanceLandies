{{-- Used by both the category form and the subcategory form. --}}
<x-admin.panel :title="__('Details')">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-admin.field :label="__('Name')" for="name" required>
            <input id="name" type="text" class="admin-input" wire:model.live.blur="name">
        </x-admin.field>
        <x-admin.field :label="__('Slug')" for="slug" required :hint="__('Made from the name. You can change it.')">
            <input id="slug" type="text" class="admin-input" wire:model.live.blur="slug">
        </x-admin.field>
        <x-admin.field :label="__('Description')" for="description" class="sm:col-span-2">
            <textarea id="description" rows="4" class="admin-input" wire:model="description"></textarea>
        </x-admin.field>
        <x-admin.field :label="__('Sort order')" for="sort_order" :hint="__('Lower numbers come first.')">
            <input id="sort_order" type="number" min="0" class="admin-input" wire:model="sort_order">
        </x-admin.field>
        <div class="sm:pt-8">
            <label class="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" class="admin-check" wire:model="status"> {{ __('Active') }}
            </label>
        </div>
    </div>
</x-admin.panel>

<x-admin.panel :title="__('Image')" :note="__('JPG, PNG or WebP, up to 4 MB.')">
    @php
        $preview = $image ? $image->temporaryUrl() : ($savedImage ? asset('storage/'.$savedImage) : null);
    @endphp
    <div class="flex flex-wrap items-center gap-5">
        @if ($preview)
            <img src="{{ $preview }}" alt="" class="h-28 w-28 rounded-xl border border-line object-cover">
        @endif
        <div class="space-y-2">
            <label for="image" class="sr-only">{{ __('Image') }}</label>
            <input id="image" type="file" accept=".jpg,.jpeg,.png,.webp" wire:model="image" class="block text-sm">
            <p wire:loading wire:target="image" class="text-sm text-ink/55">{{ __('Uploading…') }}</p>
            @if ($preview)
                <button type="button" class="admin-link-danger" wire:click="removeImage">{{ __('Remove image') }}</button>
            @endif
            @error('image') <p class="text-sm text-coral" role="alert">{{ $message }}</p> @enderror
        </div>
    </div>
</x-admin.panel>

@include('livewire.admin.partials.seo-fields')
