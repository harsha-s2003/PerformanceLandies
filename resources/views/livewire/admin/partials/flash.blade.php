@if (session('catalog-status'))
    <p class="rounded-lg border border-pine/20 bg-pine/10 px-4 py-3 text-sm text-pine" role="status">{{ session('catalog-status') }}</p>
@endif
@if (session('catalog-error'))
    <p class="rounded-lg border border-coral/20 bg-coral/10 px-4 py-3 text-sm text-coral" role="alert">{{ session('catalog-error') }}</p>
@endif
