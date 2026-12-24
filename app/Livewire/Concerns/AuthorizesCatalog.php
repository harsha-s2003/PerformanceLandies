<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * Checks the `manage-catalog` permission on every request a component
 * handles: the page load and each later Livewire action. The `admin` route
 * middleware alone only covers the page load.
 */
trait AuthorizesCatalog
{
    public function bootAuthorizesCatalog(): void
    {
        Gate::authorize('manage-catalog');
    }
}
