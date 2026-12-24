@php
    $navItems = [
        ['label' => 'Overview', 'route' => 'admin.dashboard', 'icon' => 'M3.75 13.5h6v6.75h-6zM3.75 3.75h6v6.75h-6zM14.25 3.75h6v4.5h-6zM14.25 11.25h6v9h-6z'],
        ['label' => 'Orders', 'route' => null, 'icon' => 'M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z'],
        ['label' => 'Categories', 'route' => 'admin.categories.index', 'active' => ['admin.categories.*', 'admin.subcategories.*'], 'icon' => 'M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z'],
        ['label' => 'Products', 'route' => 'admin.products.index', 'active' => ['admin.products.*'], 'icon' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z'],
        ['label' => 'Customers', 'route' => null, 'icon' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z'],
        ['label' => 'Discounts', 'route' => null, 'icon' => 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3ZM6 6h.008v.008H6V6Z'],
    ];
    $user = auth()->user();
    $initials = collect(explode(' ', $user->name))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=bricolage-grotesque:500,600,700|figtree:400,500,600|jetbrains-mono:500&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-mist text-ink">
        <div x-data="{ nav: false }" @keydown.escape.window="nav = false" class="min-h-screen lg:pl-64">

            {{-- Mobile backdrop --}}
            <div x-cloak x-show="nav" x-transition.opacity @click="nav = false"
                 class="fixed inset-0 z-30 bg-ink/60 lg:hidden"></div>

            {{-- Sidebar --}}
            <aside :class="nav && '!translate-x-0'"
                   class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-ink text-white/70 transition-transform duration-200 motion-reduce:transition-none lg:translate-x-0"
                   aria-label="{{ __('Admin navigation') }}">
                <div class="flex h-16 items-center gap-3 px-6">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-volt font-display text-sm font-bold text-white">
                        {{ mb_strtoupper(mb_substr(config('app.name', 'L'), 0, 1)) }}
                    </span>
                    <div class="leading-tight">
                        <p class="font-display text-[15px] font-semibold text-white">{{ config('app.name', 'Laravel') }}</p>
                        <p class="text-[11px] uppercase tracking-[0.14em] text-white/40">{{ __('Admin') }}</p>
                    </div>
                </div>

                <nav class="mt-4 flex-1 space-y-8 overflow-y-auto px-3">
                    <div>
                        <p class="px-3 pb-2 text-[11px] font-medium uppercase tracking-[0.14em] text-white/35">{{ __('Store') }}</p>
                        <ul class="space-y-0.5">
                            @foreach ($navItems as $item)
                                @php $active = $item['route'] && request()->routeIs($item['active'] ?? $item['route']); @endphp
                                <li>
                                    @if ($item['route'])
                                        <a href="{{ route($item['route']) }}"
                                           @if ($active) aria-current="page" @endif
                                           class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-volt {{ $active ? 'bg-white/10 text-white' : 'hover:bg-white/5 hover:text-white' }}">
                                            <svg class="h-5 w-5 {{ $active ? 'text-volt' : 'text-white/40 group-hover:text-white/70' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" /></svg>
                                            {{ __($item['label']) }}
                                        </a>
                                    @else
                                        <span aria-disabled="true" class="flex cursor-not-allowed items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-white/35">
                                            <svg class="h-5 w-5 text-white/25" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" /></svg>
                                            {{ __($item['label']) }}
                                            <span class="ml-auto rounded bg-white/5 px-1.5 py-0.5 text-[10px] uppercase tracking-wider text-white/40">{{ __('Soon') }}</span>
                                        </span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div>
                        <p class="px-3 pb-2 text-[11px] font-medium uppercase tracking-[0.14em] text-white/35">{{ __('Account') }}</p>
                        <ul class="space-y-0.5">
                            <li>
                                @php $active = request()->routeIs('admin.profile'); @endphp
                                <a href="{{ route('admin.profile') }}" @if ($active) aria-current="page" @endif
                                   class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-volt {{ $active ? 'bg-white/10 text-white' : 'hover:bg-white/5 hover:text-white' }}">
                                    <svg class="h-5 w-5 {{ $active ? 'text-volt' : 'text-white/40 group-hover:text-white/70' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
                                    {{ __('Profile') }}
                                </a>
                            </li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="group flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-white/5 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-volt">
                                        <svg class="h-5 w-5 text-white/40 group-hover:text-white/70" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" /></svg>
                                        {{ __('Log out') }}
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </nav>

                <div class="border-t border-white/10 px-6 py-4 text-xs text-white/35">
                    {{ now()->format('l, j F Y') }}
                </div>
            </aside>

            {{-- Top bar --}}
            <header class="sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-line bg-mist/85 px-4 backdrop-blur sm:px-6 lg:px-10">
                <button type="button" @click="nav = true"
                        class="-ml-1 rounded-lg p-2 text-ink/60 hover:bg-white hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-volt lg:hidden"
                        aria-label="{{ __('Open navigation') }}">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                </button>

                <p class="text-sm text-ink/50">{{ $title ?? '' }}</p>

                <a href="{{ route('admin.profile') }}"
                   class="ml-auto flex items-center gap-3 rounded-full py-1 pl-3 pr-1 text-sm hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-volt">
                    <span class="hidden text-right leading-tight sm:block">
                        <span class="block font-medium">{{ $user->name }}</span>
                        <span class="block text-xs text-ink/50">{{ $user->email }}</span>
                    </span>
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-volt-soft font-display text-sm font-semibold text-volt">{{ mb_strtoupper($initials) }}</span>
                </a>
            </header>

            <main class="px-4 py-8 sm:px-6 lg:px-10">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
