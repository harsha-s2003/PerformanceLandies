<div>
    @if ($paginator->hasPages())
        <nav class="flex items-center justify-between border-t border-line px-5 py-3 text-sm" aria-label="{{ __('Pages') }}">
            <button type="button" class="admin-btn-quiet" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage())>{{ __('Previous') }}</button>
            <span class="text-ink/55">{{ __('Page :page of :last', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
            <button type="button" class="admin-btn-quiet" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages())>{{ __('Next') }}</button>
        </nav>
    @endif
</div>
