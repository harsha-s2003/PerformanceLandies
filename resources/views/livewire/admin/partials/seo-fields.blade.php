<x-admin.panel :title="__('SEO')" :note="__('Shown by search engines.')">
    <div class="grid gap-5">
        <x-admin.field :label="__('Meta title')" for="meta_title">
            <input id="meta_title" type="text" class="admin-input" wire:model="meta_title">
        </x-admin.field>
        <x-admin.field :label="__('Meta description')" for="meta_description">
            <textarea id="meta_description" rows="3" class="admin-input" wire:model="meta_description"></textarea>
        </x-admin.field>
        <x-admin.field :label="__('Meta keywords')" for="meta_keywords" :hint="__('Separate with commas.')">
            <input id="meta_keywords" type="text" class="admin-input" wire:model="meta_keywords">
        </x-admin.field>
    </div>
</x-admin.panel>
