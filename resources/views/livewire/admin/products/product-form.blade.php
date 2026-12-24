@php
    $imageCards = [];
    foreach ($this->savedImages as $saved) {
        $imageCards[] = ['key' => (string) $saved->id, 'url' => asset('storage/'.$saved->image), 'remove' => "removeSavedImage({$saved->id})", 'new' => false];
    }
    foreach ($newImages as $key => $file) {
        $imageCards[] = ['key' => $key, 'url' => $file->temporaryUrl(), 'remove' => "removeNewImage('{$key}')", 'new' => true];
    }
@endphp

<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <a href="{{ route('admin.products.index') }}" class="admin-link">&larr; {{ __('Products') }}</a>
        <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $product ? __('Edit product') : __('New product') }}</h1>
    </div>

    @if ($this->categories->isEmpty())
        <p class="rounded-lg border border-coral/20 bg-coral/10 px-4 py-3 text-sm text-coral">
            {{ __('A product needs a category.') }}
            <a href="{{ route('admin.categories.create') }}" class="font-medium underline">{{ __('Add a category first') }}</a>
        </p>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{-- A --}}
        <x-admin.panel :title="__('Basic details')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.field :label="__('Product name')" for="name" required>
                    <input id="name" type="text" class="admin-input" wire:model.live.blur="name">
                </x-admin.field>
                <x-admin.field :label="__('Slug')" for="slug" required :hint="__('Made from the name. You can change it.')">
                    <input id="slug" type="text" class="admin-input" wire:model.live.blur="slug">
                </x-admin.field>
                <x-admin.field :label="__('SKU')" for="sku" required>
                    <input id="sku" type="text" class="admin-input" wire:model="sku">
                </x-admin.field>
                <x-admin.field :label="__('Product type')" for="product_type" required>
                    <select id="product_type" class="admin-input" wire:model.live="product_type">
                        @foreach (App\Enums\ProductType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <div class="flex flex-wrap gap-6 sm:col-span-2">
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="status"> {{ __('Active') }}</label>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="is_featured"> {{ __('Featured') }}</label>
                </div>
            </div>
        </x-admin.panel>

        {{-- B --}}
        <x-admin.panel :title="__('Category')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.field :label="__('Category')" for="category_id" required>
                    <select id="category_id" class="admin-input" wire:model.live="category_id">
                        <option value="">{{ __('Choose a category') }}</option>
                        @foreach ($this->categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}{{ $category->status ? '' : ' ('.__('inactive').')' }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('Subcategory')" for="subcategory_id" :hint="$category_id !== '' && $this->subcategories->isEmpty() ? __('This category has no subcategories.') : __('Optional.')">
                    <select id="subcategory_id" class="admin-input" wire:model="subcategory_id" wire:key="subcategories-of-{{ $category_id }}" @disabled($this->subcategories->isEmpty())>
                        <option value="">{{ __('No subcategory') }}</option>
                        @foreach ($this->subcategories as $subcategory)
                            <option value="{{ $subcategory->id }}">{{ $subcategory->name }}{{ $subcategory->status ? '' : ' ('.__('inactive').')' }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
            </div>
        </x-admin.panel>

        {{-- C --}}
        <x-admin.panel :title="__('Description')">
            <div class="grid gap-5">
                <x-admin.field :label="__('Short description')" for="short_description">
                    <textarea id="short_description" rows="2" class="admin-input" wire:model="short_description"></textarea>
                </x-admin.field>
                <x-admin.field :label="__('Full description')" for="description">
                    <textarea id="description" rows="7" class="admin-input" wire:model="description"></textarea>
                </x-admin.field>
            </div>
        </x-admin.panel>

        {{-- D --}}
        <x-admin.panel :title="__('Pricing')">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-admin.field :label="__('Regular price (₹)')" for="regular_price" required>
                    <input id="regular_price" type="number" step="0.01" min="0" class="admin-input" wire:model="regular_price">
                </x-admin.field>
                <x-admin.field :label="__('Sale price (₹)')" for="sale_price">
                    <input id="sale_price" type="number" step="0.01" min="0" class="admin-input" wire:model="sale_price">
                </x-admin.field>
                <x-admin.field :label="__('Cost price (₹)')" for="cost_price" :hint="__('What you pay for it.')">
                    <input id="cost_price" type="number" step="0.01" min="0" class="admin-input" wire:model="cost_price">
                </x-admin.field>
            </div>
        </x-admin.panel>

        {{-- E --}}
        <x-admin.panel :title="__('Specifications')">
            <div class="grid grid-cols-2 gap-5 sm:grid-cols-4">
                <x-admin.field :label="__('Weight (kg)')" for="weight">
                    <input id="weight" type="number" step="0.001" min="0" class="admin-input" wire:model="weight">
                </x-admin.field>
                @foreach (['length' => __('Length (cm)'), 'width' => __('Width (cm)'), 'height' => __('Height (cm)')] as $field => $label)
                    <x-admin.field :label="$label" :for="$field">
                        <input id="{{ $field }}" type="number" step="0.01" min="0" class="admin-input" wire:model="{{ $field }}">
                    </x-admin.field>
                @endforeach
            </div>
        </x-admin.panel>

        {{-- F --}}
        <x-admin.panel :title="__('Images')" :note="__('JPG, PNG or WebP, up to 4 MB each, :max images at most.', ['max' => $this::MAX_IMAGES])">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.field :label="__('Main image')" for="mainUpload">
                    <input id="mainUpload" type="file" accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm" wire:model="mainUpload">
                </x-admin.field>
                <x-admin.field :label="__('More images')" for="galleryUploads" :hint="__('You can choose several files.')">
                    <input id="galleryUploads" type="file" multiple accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm" wire:model="galleryUploads">
                </x-admin.field>
            </div>
            @error('galleryUploads.*') <p class="mt-2 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
            @error('newImages.*') <p class="mt-2 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
            <p wire:loading wire:target="mainUpload, galleryUploads" class="mt-3 text-sm text-ink/55">{{ __('Uploading…') }}</p>

            @if ($imageCards)
                <ul class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($imageCards as $card)
                        @php $isPrimary = $primaryImage === $card['key']; @endphp
                        <li wire:key="image-{{ $card['key'] }}" class="rounded-xl border p-2 {{ $isPrimary ? 'border-volt ring-1 ring-volt' : 'border-line' }}">
                            <div class="relative">
                                <img src="{{ $card['url'] }}" alt="" class="aspect-square w-full rounded-lg bg-mist object-cover">
                                @if ($isPrimary)
                                    <span class="absolute left-2 top-2 rounded bg-volt px-2 py-0.5 text-xs font-medium text-white">{{ __('Main') }}</span>
                                @endif
                                @if ($card['new'])
                                    <span class="absolute right-2 top-2 rounded bg-white px-2 py-0.5 text-xs font-medium">{{ __('Not saved') }}</span>
                                @endif
                            </div>
                            <label for="alt-{{ $card['key'] }}" class="sr-only">{{ __('Alt text') }}</label>
                            <input id="alt-{{ $card['key'] }}" type="text" class="admin-input mt-2" placeholder="{{ __('Alt text') }}" wire:model="altTexts.{{ $card['key'] }}">
                            @error('altTexts.'.$card['key']) <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                            <div class="mt-2 flex justify-between gap-2 px-1">
                                @if (! $isPrimary)
                                    <button type="button" class="admin-link" wire:click="makePrimary('{{ $card['key'] }}')">{{ __('Set as main') }}</button>
                                @endif
                                <button type="button" class="admin-link-danger ml-auto" wire:click="{{ $card['remove'] }}">{{ __('Remove') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($removedImages)
                <p class="mt-4 text-sm text-ink/55">{{ trans_choice(':count saved image will be deleted when you save.|:count saved images will be deleted when you save.', count($removedImages)) }}</p>
            @endif
        </x-admin.panel>

        {{-- G --}}
        <x-admin.panel :title="__('Variants')" :note="$product_type === 'variable' ? __('Leave a price empty to use the product price.') : __('Choose Variable as the product type to sell different sizes or colors.')">
            @error('variants') <p class="mb-4 text-sm text-coral" role="alert">{{ $message }}</p> @enderror

            <div class="space-y-4">
                @foreach ($variants as $key => $row)
                    <fieldset wire:key="variant-{{ $key }}" class="rounded-xl border border-line p-4">
                        <legend class="px-1 text-sm font-medium text-ink/55">{{ __('Variant :n', ['n' => $loop->iteration]) }}</legend>
                        <div class="grid grid-cols-2 gap-4 lg:grid-cols-6">
                            @foreach ([
                                ['variant_name', __('Name'), 'text', __('Small / Black'), 'col-span-2 lg:col-span-3', true],
                                ['sku', __('SKU'), 'text', '', 'col-span-2 lg:col-span-3', true],
                                ['size', __('Size'), 'text', '', '', false],
                                ['color', __('Color'), 'text', '', '', false],
                                ['price', __('Price (₹)'), 'number', '', '', false],
                                ['sale_price', __('Sale price (₹)'), 'number', '', '', false],
                            ] as [$field, $label, $type, $placeholder, $span, $required])
                                <x-admin.field :label="$label" for="variants.{{ $key }}.{{ $field }}" :class="$span" :required="$required">
                                    <input id="variants.{{ $key }}.{{ $field }}" type="{{ $type }}" @if ($type === 'number') step="0.01" min="0" @endif class="admin-input" placeholder="{{ $placeholder }}" wire:model="variants.{{ $key }}.{{ $field }}">
                                </x-admin.field>
                            @endforeach
                            <label class="flex items-center gap-2 text-sm font-medium lg:pt-6"><input type="checkbox" class="admin-check" wire:model="variants.{{ $key }}.status"> {{ __('Active') }}</label>
                            <button type="button" class="admin-link-danger justify-self-end lg:pt-6" wire:click="removeVariant('{{ $key }}')">{{ __('Remove') }}</button>
                        </div>
                    </fieldset>
                @endforeach
            </div>

            @if ($product_type === 'variable')
                <button type="button" class="admin-btn-quiet mt-4" wire:click="addVariant">{{ __('Add variant') }}</button>
            @endif
            @if ($removedVariants)
                <p class="mt-4 text-sm text-ink/55">{{ trans_choice(':count saved variant will be deleted when you save.|:count saved variants will be deleted when you save.', count($removedVariants)) }}</p>
            @endif
        </x-admin.panel>

        {{-- H --}}
        @include('livewire.admin.partials.seo-fields')

        <div class="flex flex-wrap items-center justify-end gap-3">
            @if ($errors->any())
                <p class="mr-auto text-sm text-coral" role="alert">{{ __('Not saved. Please fix the fields marked in red.') }}</p>
            @endif
            <a href="{{ route('admin.products.index') }}" class="admin-btn-quiet">{{ __('Cancel') }}</a>
            <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="save, mainUpload, galleryUploads">{{ __('Save product') }}</button>
        </div>
    </form>
</div>
