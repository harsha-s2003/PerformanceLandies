import Alpine from 'alpinejs';

// Livewire ships its own copy of Alpine and starts it on pages that render a
// Livewire component. Only start Breeze's Alpine on the other pages, so the
// two never run at the same time.
if (! window.Livewire) {
    window.Alpine = Alpine;

    Alpine.start();
}
