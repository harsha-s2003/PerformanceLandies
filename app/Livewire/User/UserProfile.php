<?php

namespace App\Livewire\User;

use App\Livewire\Concerns\ManagesProfile;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('My Profile')]
class UserProfile extends Component
{
    use ManagesProfile;

    public function render(): View
    {
        return view('livewire.user.user-profile');
    }
}
