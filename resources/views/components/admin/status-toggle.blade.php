@props(['active'])

<button type="button" {{ $attributes }}
        class="rounded-full px-2.5 py-1 text-xs font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-volt {{ $active ? 'bg-pine/10 text-pine' : 'bg-ink/5 text-ink/55' }}"
        title="{{ $active ? __('Click to deactivate') : __('Click to activate') }}">
    {{ $active ? __('Active') : __('Inactive') }}
</button>
