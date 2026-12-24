<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesProfile;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Admin Profile')]
class AdminProfile extends Component
{
    use ManagesProfile;

    public function render(): View
    {
        return view('livewire.admin.admin-profile');
    }
}
