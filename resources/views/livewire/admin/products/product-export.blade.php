<div class="mx-auto max-w-4xl space-y-6">
    <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Export products') }}</h1>

    <x-admin.panel :title="__('Which products?')" :note="__('Leave everything on “All” to export the whole store.')">
        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.field :label="__('Category')" for="category">
                <select id="category" class="admin-input" wire:model.live="category">
                    <option value="">{{ __('All') }}</option>
                    <option value="none">{{ __('No category') }}</option>
                    @foreach ($categories as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select>
            </x-admin.field>
            <x-admin.field :label="__('Brand')" for="brand">
                <select id="brand" class="admin-input" wire:model.live="brand">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($brands as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select>
            </x-admin.field>
            <x-admin.field :label="__('Product type')" for="type">
                <select id="type" class="admin-input" wire:model.live="type">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($types as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </select>
            </x-admin.field>
            <x-admin.field :label="__('Status')" for="status">
                <select id="status" class="admin-input" wire:model.live="status">
                    <option value="">{{ __('All') }}</option>
                    <option value="published">{{ __('Published') }}</option>
                    <option value="draft">{{ __('Not published') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="inactive">{{ __('Inactive') }}</option>
                </select>
            </x-admin.field>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-4 border-t border-line pt-5">
            @if ($count)
                <a href="{{ route('admin.products.export.download', $filters) }}" class="admin-btn">{{ trans_choice('Export :count product|Export :count products', $count) }}</a>
            @else
                <p class="text-sm text-ink/55">{{ __('No products to export.') }}</p>
            @endif
            @if ($withoutSku)
                <p class="text-sm text-coral">{{ trans_choice(':count of them has no SKU. It is exported, but cannot be imported again without one.|:count of them have no SKU. They are exported, but cannot be imported again without one.', $withoutSku) }}</p>
            @endif
        </div>
    </x-admin.panel>

    <x-admin.panel :title="__('Good to know')">
        <ul class="list-disc space-y-2 pl-5 text-sm text-ink/70">
            <li>{{ __('To export only certain products, tick them in the product listing and choose “Export to Excel”.') }}</li>
            <li>{{ __('You can edit the Excel file and import it again. Products are matched by SKU, so do not change that column.') }}</li>
        </ul>
        <div class="mt-4 flex flex-wrap gap-5">
            <a href="{{ route('admin.products.index') }}" class="admin-link">{{ __('Product listing') }}</a>
            <a href="{{ route('admin.products.import') }}" class="admin-link">{{ __('Import products') }}</a>
        </div>
    </x-admin.panel>
</div>
