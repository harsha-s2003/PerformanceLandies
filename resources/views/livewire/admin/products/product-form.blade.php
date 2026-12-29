<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <a href="{{ route('admin.products.index') }}" class="admin-link">&larr; {{ __('Products') }}</a>
        <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight">{{ $product ? __('Edit product') : __('New product') }}</h1>
    </div>

    <form wire:submit="save" class="space-y-6">
        {{-- A --}}
        <x-admin.panel :title="__('Basic information')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.field :label="__('Product name')" for="name" required>
                    <input id="name" type="text" class="admin-input" wire:model.live.blur="name">
                </x-admin.field>
                <x-admin.field :label="__('Slug')" for="slug" required :hint="__('Made from the name. You can change it.')">
                    <input id="slug" type="text" class="admin-input" wire:model.live.blur="slug">
                </x-admin.field>
                <x-admin.field :label="__('Product type')" for="product_type" required
                               :hint="$removedVariants ? trans_choice(':count saved variant will be deleted when you save.|:count saved variants will be deleted when you save.', count($removedVariants)) : null">
                    <select id="product_type" class="admin-input" wire:model.live="product_type">
                        @foreach ($this->productTypes() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('SKU')" for="sku" :hint="__('Must be different for every product.')">
                    <input id="sku" type="text" class="admin-input" wire:model="sku">
                </x-admin.field>
                <x-admin.field :label="__('GTIN, UPC or EAN')" for="gtin" :hint="__('The barcode number.')">
                    <input id="gtin" type="text" class="admin-input" wire:model="gtin">
                </x-admin.field>
                <x-admin.field :label="__('MPN')" for="mpn" :hint="__('The manufacturer part number.')">
                    <input id="mpn" type="text" class="admin-input" wire:model="mpn">
                </x-admin.field>
                <x-admin.field :label="__('Show in')" for="catalog_visibility">
                    <select id="catalog_visibility" class="admin-input" wire:model="catalog_visibility">
                        @foreach ($this::VISIBILITIES as $value => $label)
                            <option value="{{ $value }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <div class="flex flex-wrap gap-x-6 gap-y-3 sm:col-span-2">
                    @foreach ([
                        'published' => __('Published'), 'status' => __('Active'), 'is_featured' => __('Featured'),
                        'is_virtual' => __('Virtual (not shipped)'), 'allow_customer_reviews' => __('Allow reviews'),
                    ] as $field => $label)
                        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="{{ $field }}"> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
        </x-admin.panel>

        {{-- B --}}
        <x-admin.panel :title="__('Categories')" :note="__('Tick one or more, or leave all empty. Subcategories appear under a ticked category.')">
            @if ($this->categories->isEmpty())
                <p class="text-sm text-ink/55">{{ __('No categories yet.') }} <a href="{{ route('admin.categories.create') }}" class="admin-link">{{ __('Add a category') }}</a></p>
            @else
                <div x-data="{ find: '' }">
                    <label for="find-category" class="sr-only">{{ __('Find a category') }}</label>
                    <input id="find-category" type="search" class="admin-input mb-3 max-w-sm" placeholder="{{ __('Find a category') }}" x-model="find" x-on:keydown.enter.prevent>
                    <ul class="max-h-80 space-y-1 overflow-y-auto rounded-xl border border-line p-3">
                        @foreach ($this->categories as $category)
                            @php $ticked = in_array((string) $category->id, $categoryIds); @endphp
                            <li wire:key="category-{{ $category->id }}" data-name="{{ mb_strtolower($category->name) }}"
                                x-show="$el.dataset.name.includes(find.trim().toLowerCase()) || {{ $ticked ? 'true' : 'false' }}">
                                <label class="flex items-center gap-2 py-1 text-sm font-medium">
                                    <input type="checkbox" class="admin-check" value="{{ $category->id }}" wire:model.live="categoryIds">
                                    {{ $category->name }}@unless ($category->status) <span class="text-ink/45">({{ __('inactive') }})</span>@endunless
                                </label>
                                @if ($ticked && $this->subcategories->has($category->id))
                                    <ul class="mb-2 ml-6 border-l border-line pl-4">
                                        @foreach ($this->subcategories[$category->id] as $subcategory)
                                            <li wire:key="subcategory-{{ $subcategory->id }}">
                                                <label class="flex items-center gap-2 py-1 text-sm">
                                                    <input type="checkbox" class="admin-check" value="{{ $subcategory->id }}" wire:model="subcategoryIds">
                                                    {{ $subcategory->name }}@unless ($subcategory->status) <span class="text-ink/45">({{ __('inactive') }})</span>@endunless
                                                </label>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @foreach (['categoryIds.*', 'subcategoryIds.*'] as $field)
                @error($field) <p class="mt-2 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
            @endforeach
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
        <x-admin.panel :title="__('Price and tax')">
            <div class="grid gap-5 sm:grid-cols-3">
                @foreach ([
                    'regular_price' => [__('Regular price ($)'), null], 'sale_price' => [__('Sale price ($)'), null],
                    'cost_price' => [__('Cost price ($)'), __('What you pay for it.')],
                ] as $field => [$label, $hint])
                    <x-admin.field :label="$label" :for="$field" :hint="$hint">
                        <input id="{{ $field }}" type="number" step="any" min="0" class="admin-input" wire:model="{{ $field }}">
                    </x-admin.field>
                @endforeach
                <x-admin.field :label="__('Sale starts')" for="sale_price_starts_at" :hint="__('Time zone: :zone', ['zone' => config('app.timezone')])">
                    <input id="sale_price_starts_at" type="datetime-local" class="admin-input" wire:model="sale_price_starts_at">
                </x-admin.field>
                <x-admin.field :label="__('Sale ends')" for="sale_price_ends_at" :hint="__('Leave dates empty for no time limit.')">
                    <input id="sale_price_ends_at" type="datetime-local" class="admin-input" wire:model="sale_price_ends_at">
                </x-admin.field>
                <div class="hidden sm:block"></div>
                <x-admin.field :label="__('Tax status')" for="tax_status">
                    <select id="tax_status" class="admin-input" wire:model="tax_status">
                        @foreach ($this::TAX_STATUSES as $value => $label)
                            <option value="{{ $value }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('Tax class')" for="tax_class" :hint="__('Leave empty for the standard rate.')">
                    <input id="tax_class" type="text" list="tax-classes" class="admin-input" wire:model="tax_class">
                    <datalist id="tax-classes">@foreach ($this->knownClasses['tax_class'] as $value)<option value="{{ $value }}"></option>@endforeach</datalist>
                </x-admin.field>
            </div>
        </x-admin.panel>

        {{-- E --}}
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

            @if ($imageOrder)
                <p class="mt-6 text-sm text-ink/55">{{ __('Drag a picture to change the order, or use the arrows.') }}</p>
                <ul class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4" wire:sort="sortImages">
                    @foreach ($imageOrder as $key)
                        @php
                            $isNew = isset($newImages[$key]);
                            $isPrimary = $primaryImage === $key;
                            $url = $isNew ? $newImages[$key]->temporaryUrl() : $this->savedImages->get((int) $key)?->url();
                        @endphp
                        <li wire:key="image-{{ $key }}" wire:sort:item="{{ $key }}" class="rounded-xl border bg-white p-2 {{ $isPrimary ? 'border-volt ring-1 ring-volt' : 'border-line' }}">
                            <div class="relative cursor-move" wire:sort:handle>
                                @if ($url)
                                    <img src="{{ $url }}" alt="" draggable="false" class="aspect-square w-full rounded-lg bg-mist object-cover">
                                @else
                                    <p class="grid aspect-square w-full place-items-center rounded-lg bg-mist p-3 text-center text-xs text-ink/55" title="{{ $this->savedImages->get((int) $key)?->original_url }}">{{ __('Picture not downloaded yet') }}</p>
                                @endif
                                @if ($isPrimary)
                                    <span class="absolute left-2 top-2 rounded bg-volt px-2 py-0.5 text-xs font-medium text-white">{{ __('Main') }}</span>
                                @endif
                                @if ($isNew)
                                    <span class="absolute bottom-2 right-2 rounded bg-white px-2 py-0.5 text-xs font-medium">{{ __('Not saved') }}</span>
                                @endif
                            </div>
                            <label for="alt-{{ $key }}" class="sr-only">{{ __('Alt text') }}</label>
                            <input id="alt-{{ $key }}" type="text" class="admin-input mt-2" placeholder="{{ __('Alt text') }}" wire:model="altTexts.{{ $key }}">
                            @error('altTexts.'.$key) <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 px-1">
                                <button type="button" class="admin-link disabled:opacity-30" wire:click="moveImage('{{ $key }}', -1)" aria-label="{{ __('Move earlier') }}" @disabled($loop->first)>&larr;</button>
                                <button type="button" class="admin-link disabled:opacity-30" wire:click="moveImage('{{ $key }}', 1)" aria-label="{{ __('Move later') }}" @disabled($loop->last)>&rarr;</button>
                                @unless ($isPrimary)
                                    <button type="button" class="admin-link" wire:click="makePrimary('{{ $key }}')">{{ __('Set main') }}</button>
                                @endunless
                                <button type="button" class="admin-link-danger ml-auto" wire:click="removeImage('{{ $key }}')">{{ __('Remove') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($removedImages)
                <p class="mt-4 text-sm text-ink/55">{{ trans_choice(':count saved image will be deleted when you save.|:count saved images will be deleted when you save.', count($removedImages)) }}</p>
            @endif
        </x-admin.panel>

        {{-- F --}}
        <x-admin.panel :title="__('Attributes')" :note="__('Facts about the part. Type a value and press Enter; use | to add several at once. Empty rows are not saved.')">
            @error('specs') <p class="mb-4 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
            <ul class="divide-y divide-line rounded-xl border border-line">
                @foreach ($specs as $key => $row)
                    <li wire:key="spec-{{ $key }}" class="grid gap-3 p-4 lg:grid-cols-[12rem_1fr_auto]">
                        <div>
                            <label for="specs.{{ $key }}.name" class="sr-only">{{ __('Attribute name') }}</label>
                            <input id="specs.{{ $key }}.name" type="text" class="admin-input" placeholder="{{ __('Attribute name') }}" wire:model="specs.{{ $key }}.name">
                            @error("specs.{$key}.name") <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div x-data="{
                                draft: '',
                                get values() { return $wire.specs['{{ $key }}']?.values ?? [] },
                                add() {
                                    const typed = this.draft.split('|').map((v) => v.trim()).filter((v) => v !== '');
                                    if (typed.length) $wire.specs['{{ $key }}'].values = [...new Set([...this.values, ...typed])];
                                    this.draft = '';
                                },
                                remove(value) { $wire.specs['{{ $key }}'].values = this.values.filter((v) => v !== value) },
                            }">
                            <div class="flex flex-wrap items-center gap-2" wire:ignore>
                                <template x-for="value in values" x-bind:key="value">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-volt-soft py-1 pl-3 pr-2 text-sm text-volt">
                                        <span x-text="value"></span>
                                        <button type="button" class="rounded-full px-1 hover:text-coral focus:outline-none focus-visible:ring-2 focus-visible:ring-volt" x-on:click="remove(value)" x-bind:aria-label="'{{ __('Remove') }} ' + value">&times;</button>
                                    </span>
                                </template>
                                <input type="text" class="admin-input !w-48" placeholder="{{ __('Add a value') }}" aria-label="{{ __('Add a value') }}"
                                       x-model="draft" x-on:keydown.enter.prevent="add()" x-on:blur="add()">
                            </div>
                            @error("specs.{$key}.values") <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                            @error("specs.{$key}.values.*") <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex flex-wrap items-center gap-4 self-start pt-2 text-sm">
                            <label class="flex items-center gap-1.5"><input type="checkbox" class="admin-check" wire:model="specs.{{ $key }}.visible"> {{ __('Visible') }}</label>
                            <label class="flex items-center gap-1.5"><input type="checkbox" class="admin-check" wire:model="specs.{{ $key }}.global"> {{ __('Global') }}</label>
                            <button type="button" class="admin-link disabled:opacity-30" wire:click="moveSpec('{{ $key }}', -1)" aria-label="{{ __('Move up') }}" @disabled($loop->first)>&uarr;</button>
                            <button type="button" class="admin-link disabled:opacity-30" wire:click="moveSpec('{{ $key }}', 1)" aria-label="{{ __('Move down') }}" @disabled($loop->last)>&darr;</button>
                            <button type="button" class="admin-link-danger" wire:click="removeSpec('{{ $key }}')">{{ __('Remove') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
            <button type="button" class="admin-btn-quiet mt-4" wire:click="addSpec">{{ __('Add attribute') }}</button>
        </x-admin.panel>

        {{-- G --}}
        <x-admin.panel :title="__('Inventory')">
            <div class="grid gap-5 sm:grid-cols-3">
                <div class="flex flex-wrap gap-x-6 gap-y-3 sm:col-span-3">
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model.live="manage_stock"> {{ __('Count stock for this product') }}</label>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="backorders_allowed"> {{ __('Allow backorders') }}</label>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="sold_individually"> {{ __('Only one per order') }}</label>
                </div>
                <x-admin.field :label="__('Stock quantity')" for="stock_quantity" :required="$manage_stock">
                    <input id="stock_quantity" type="number" step="1" class="admin-input" wire:model="stock_quantity" @disabled(! $manage_stock)>
                </x-admin.field>
                <x-admin.field :label="__('Low stock amount')" for="low_stock_threshold" :hint="__('Warn when stock falls to this number.')">
                    <input id="low_stock_threshold" type="number" step="1" min="0" class="admin-input" wire:model="low_stock_threshold" @disabled(! $manage_stock)>
                </x-admin.field>
                <x-admin.field :label="__('Stock status')" for="stock_status" :hint="$manage_stock ? __('Set from the quantity when you save.') : null">
                    <select id="stock_status" class="admin-input" wire:model="stock_status" @disabled($manage_stock)>
                        @foreach (App\Enums\StockStatus::cases() as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
            </div>
        </x-admin.panel>

        <x-admin.panel :title="__('Shipping')">
            <div class="grid grid-cols-2 gap-5 sm:grid-cols-4">
                @foreach (['weight' => __('Weight (kg)'), 'length' => __('Length (cm)'), 'width' => __('Width (cm)'), 'height' => __('Height (cm)')] as $field => $label)
                    <x-admin.field :label="$label" :for="$field">
                        <input id="{{ $field }}" type="number" step="any" min="0" class="admin-input" wire:model="{{ $field }}">
                    </x-admin.field>
                @endforeach
                <x-admin.field :label="__('Shipping class')" for="shipping_class" class="col-span-2">
                    <input id="shipping_class" type="text" list="shipping-classes" class="admin-input" wire:model="shipping_class">
                    <datalist id="shipping-classes">@foreach ($this->knownClasses['shipping_class'] as $value)<option value="{{ $value }}"></option>@endforeach</datalist>
                </x-admin.field>
                <x-admin.field :label="__('Commodity code')" for="commodity_code">
                    <input id="commodity_code" type="text" class="admin-input" wire:model="commodity_code">
                </x-admin.field>
                <x-admin.field :label="__('Country of origin')" for="country_of_origin">
                    <input id="country_of_origin" type="text" class="admin-input" wire:model="country_of_origin">
                </x-admin.field>
                <x-admin.field :label="__('Customs description')" for="customs_description" class="col-span-2 sm:col-span-4">
                    <textarea id="customs_description" rows="2" class="admin-input" wire:model="customs_description"></textarea>
                </x-admin.field>
            </div>
        </x-admin.panel>

        {{-- Variants: only for a variable product --}}
        @if ($this->isVariable())
            <x-admin.panel :title="__('Variants')" :note="__('The versions a customer can choose. Leave a price empty to use the product price.')">
                @error('variants') <p class="mb-4 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                <div class="space-y-4">
                    @foreach ($variants as $key => $row)
                        <fieldset wire:key="variant-{{ $key }}" class="rounded-xl border border-line p-4">
                            <legend class="px-1 text-sm font-medium text-ink/55">{{ __('Variant :n', ['n' => $loop->iteration]) }}</legend>
                            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                                @foreach ([
                                    ['variant_name', __('Name'), 'text', __('Small / Black'), 'col-span-2', true],
                                    ['sku', __('SKU'), 'text', '', 'col-span-2', true],
                                    ['size', __('Size'), 'text', '', '', false],
                                    ['color', __('Color'), 'text', '', '', false],
                                    ['regular_price', __('Regular price ($)'), 'number', '', '', false],
                                    ['sale_price', __('Sale price ($)'), 'number', '', '', false],
                                ] as [$field, $label, $type, $placeholder, $span, $required])
                                    <x-admin.field :label="$label" for="variants.{{ $key }}.{{ $field }}" :class="$span" :required="$required">
                                        <input id="variants.{{ $key }}.{{ $field }}" type="{{ $type }}" @if ($type === 'number') step="any" min="0" @endif class="admin-input" placeholder="{{ $placeholder }}" wire:model="variants.{{ $key }}.{{ $field }}">
                                    </x-admin.field>
                                @endforeach
                            </div>
                            @foreach ($row['other'] ?? [] as $option => $pair)
                                <div wire:key="option-{{ $option }}" class="mt-4 grid grid-cols-[1fr_1fr_auto] items-start gap-4">
                                    @foreach (['name' => __('Attribute name'), 'value' => __('Attribute value')] as $field => $label)
                                        <div>
                                            <input type="text" class="admin-input" placeholder="{{ $label }}" aria-label="{{ $label }}" wire:model="variants.{{ $key }}.other.{{ $option }}.{{ $field }}">
                                            @error("variants.{$key}.other.{$option}.{$field}") <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                                        </div>
                                    @endforeach
                                    <button type="button" class="admin-link-danger pt-2" wire:click="removeVariantOption('{{ $key }}', '{{ $option }}')">{{ __('Remove') }}</button>
                                </div>
                            @endforeach
                            @error("variants.{$key}.other") <p class="mt-2 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                            <div class="mt-4 flex flex-wrap items-center gap-6">
                                <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="admin-check" wire:model="variants.{{ $key }}.status"> {{ __('Active') }}</label>
                                <button type="button" class="admin-link" wire:click="addVariantOption('{{ $key }}')">{{ __('Add another attribute') }}</button>
                                <button type="button" class="admin-link-danger ml-auto" wire:click="removeVariant('{{ $key }}')">{{ __('Remove variant') }}</button>
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <button type="button" class="admin-btn-quiet mt-4" wire:click="addVariant">{{ __('Add variant') }}</button>
            </x-admin.panel>
        @endif

        <x-admin.panel :title="__('Brand and tags')" :note="__('Choose from the list, or type a new name and press Enter.')">
            <div class="grid gap-6 sm:grid-cols-2">
                @include('livewire.admin.products.term-picker', ['type' => 'brand', 'label' => __('Brand'), 'chosen' => $brands])
                @include('livewire.admin.products.term-picker', ['type' => 'tag', 'label' => __('Tags'), 'chosen' => $tags])
            </div>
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
