@php
    $navItems = [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'M3.75 13.5h6v6.75h-6zM3.75 3.75h6v6.75h-6zM14.25 3.75h6v4.5h-6zM14.25 11.25h6v9h-6z'],
        ['label' => 'Category Management', 'route' => 'admin.categories.index', 'active' => 'admin.categories.*', 'icon' => 'M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z'],
        ['label' => 'Subcategory Management', 'route' => 'admin.subcategories.index', 'active' => 'admin.subcategories.*', 'icon' => 'M3.75 6.75h16.5M3.75 12h16.5m-8.25 5.25h8.25'],
        ['label' => 'Product Management', 'route' => 'admin.products.index', 'active' => 'admin.products.*', 'children' => [
            ['label' => 'Add Product', 'route' => 'admin.products.create'],
            ['label' => 'Product Listing', 'route' => 'admin.products.index'],
            ['label' => 'Import Products', 'route' => 'admin.products.import', 'active' => 'admin.products.import*'],
            ['label' => 'Export Products', 'route' => 'admin.products.export'],
        ], 'icon' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z'],
        ['label' => 'Brand Management', 'route' => 'admin.brands.index', 'icon' => 'M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z'],
        ['label' => 'Tag Management', 'route' => 'admin.tags.index', 'icon' => 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3ZM6 6h.008v.008H6V6Z'],
        ['label' => 'Inventory Management', 'route' => 'admin.inventory.index', 'icon' => 'M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z'],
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
                                @php $active = request()->routeIs($item['active'] ?? $item['route']); @endphp
                                <li>
                                    <a href="{{ route($item['route']) }}"
                                       @if ($active && ! isset($item['children'])) aria-current="page" @endif
                                       class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-volt {{ $active ? 'bg-white/10 text-white' : 'hover:bg-white/5 hover:text-white' }}">
                                        <svg class="h-5 w-5 {{ $active ? 'text-volt' : 'text-white/40 group-hover:text-white/70' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" /></svg>
                                        {{ __($item['label']) }}
                                    </a>
                                    @if ($active && isset($item['children']))
                                        <ul class="mb-2 ml-[1.35rem] mt-1 space-y-0.5 border-l border-white/10 pl-3">
                                            @foreach ($item['children'] as $child)
                                                @php $current = request()->routeIs($child['active'] ?? $child['route']); @endphp
                                                <li>
                                                    <a href="{{ route($child['route']) }}" @if ($current) aria-current="page" @endif
                                                       class="block rounded-lg px-3 py-1.5 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-volt {{ $current ? 'font-medium text-white' : 'text-white/55 hover:bg-white/5 hover:text-white' }}">{{ __($child['label']) }}</a>
                                                </li>
                                            @endforeach
                                        </ul>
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
