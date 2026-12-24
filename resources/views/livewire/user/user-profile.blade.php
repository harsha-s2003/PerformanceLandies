<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('My Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @include('livewire.partials.profile-forms')

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <h2 class="text-lg font-medium text-gray-900">{{ __('Delete Account') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ __('You can permanently delete your account from the account settings page.') }}
                    </p>
                    <a href="{{ route('profile.edit') }}" class="mt-4 inline-block text-sm text-red-600 underline hover:text-red-800">
                        {{ __('Go to account settings') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
