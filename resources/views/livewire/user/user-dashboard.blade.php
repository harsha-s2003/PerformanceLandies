<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('My Account') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    {{ __('Welcome, :name!', ['name' => $this->user->name]) }}
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('Account details') }}</h3>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex gap-2">
                            <dt class="text-gray-500 w-28">{{ __('Name') }}</dt>
                            <dd class="text-gray-900">{{ $this->user->name }}</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="text-gray-500 w-28">{{ __('Email') }}</dt>
                            <dd class="text-gray-900">{{ $this->user->email }}</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="text-gray-500 w-28">{{ __('Member since') }}</dt>
                            <dd class="text-gray-900">{{ $this->user->created_at?->toFormattedDateString() }}</dd>
                        </div>
                    </dl>
                    <a href="{{ route('user.profile') }}" wire:navigate class="mt-4 inline-block text-sm text-indigo-600 underline hover:text-indigo-800">
                        {{ __('Edit profile') }}
                    </a>
                </div>

                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('My orders') }}</h3>
                    <p class="mt-4 text-sm text-gray-600">{{ __('Your order history will appear here.') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
