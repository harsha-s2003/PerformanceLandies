@php
    $revenue = $this->revenue;
    $statusStyles = [
        'Paid' => 'bg-volt-soft text-volt',
        'Processing' => 'bg-ink/5 text-ink/70',
        'Shipped' => 'bg-pine/10 text-pine',
        'Refunded' => 'bg-coral/10 text-coral',
    ];
@endphp

<div class="mx-auto max-w-7xl space-y-6">

    {{-- Page heading --}}
    <div class="flex flex-wrap items-end justify-between gap-4 motion-safe:animate-rise">
        <div>
            <p class="text-sm text-ink/55">{{ $greeting }}, {{ str(auth()->user()->name)->before(' ') }}</p>
            <h1 class="font-display text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Store overview') }}</h1>
        </div>
        <div class="max-w-sm sm:text-right">
            <span class="inline-flex items-center gap-2 rounded-full border border-volt/25 bg-volt-soft px-3 py-1 text-xs font-medium text-volt">
                <span class="h-1.5 w-1.5 rounded-full bg-volt" aria-hidden="true"></span>
                {{ __('Sample sales data') }}
            </span>
            <p class="mt-1.5 text-xs text-ink/45">{{ __("Orders and products aren't connected yet. Customer figures are live.") }}</p>
        </div>
    </div>

    {{-- Revenue + needs attention --}}
    <div class="grid gap-6 lg:grid-cols-3">

        {{-- Revenue with weekly splits --}}
        <section class="overflow-hidden rounded-2xl border border-line bg-white lg:col-span-2" aria-labelledby="revenue-heading">
            <div class="flex flex-wrap items-start justify-between gap-4 px-6 pt-6">
                <div>
                    <h2 id="revenue-heading" class="text-sm font-medium text-ink/55">{{ __('Revenue, last 7 days') }}</h2>
                    <div class="mt-1 flex items-baseline gap-3">
                        <p class="font-display text-4xl font-semibold tracking-tight">{{ $revenue['totalLabel'] }}</p>
                        <x-admin.change :value="$revenue['change']" suffix="% vs last week" />
                    </div>
                </div>
                <ul class="flex items-center gap-4 text-xs text-ink/55">
                    <li class="flex items-center gap-2"><span class="h-0.5 w-5 rounded bg-volt" aria-hidden="true"></span>{{ __('This week') }}</li>
                    <li class="flex items-center gap-2"><span class="w-5 border-t-2 border-dashed border-ink/25" aria-hidden="true"></span>{{ __('Last week') }}</li>
                </ul>
            </div>

            {{-- Chart and splits scroll together on narrow screens so days stay aligned --}}
            <div class="mt-6 overflow-x-auto">
            <div class="min-w-[600px] sm:min-w-0">
            <div class="relative h-56">
                <svg viewBox="0 0 {{ $revenue['width'] }} {{ $revenue['height'] }}" preserveAspectRatio="none" class="h-full w-full" role="img"
                     aria-label="{{ __('Revenue chart: this week compared with last week') }}">
                    <defs>
                        <linearGradient id="revenue-fill" x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0%" stop-color="#6246EA" stop-opacity="0.20" />
                            <stop offset="100%" stop-color="#6246EA" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    @foreach ($revenue['gridlines'] as $y)
                        <line x1="0" x2="{{ $revenue['width'] }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#E6E4EE" stroke-width="1" vector-effect="non-scaling-stroke" />
                    @endforeach
                    <path d="{{ $revenue['previousLine'] }}" fill="none" stroke="#17131F" stroke-opacity="0.25" stroke-width="1.5" stroke-dasharray="5 5" vector-effect="non-scaling-stroke" />
                    <path d="{{ $revenue['area'] }}" fill="url(#revenue-fill)" />
                    <path d="{{ $revenue['line'] }}" fill="none" stroke="#6246EA" stroke-width="2.5" stroke-linecap="round"
                          vector-effect="non-scaling-stroke" pathLength="1" stroke-dasharray="1" class="motion-safe:animate-draw" />
                </svg>
                {{-- "Today" marker, positioned in HTML so it stays round when the SVG stretches --}}
                <span class="absolute -translate-x-1/2 -translate-y-1/2" style="left: {{ $revenue['todayLeft'] }}%; top: {{ $revenue['todayTop'] }}%" aria-hidden="true">
                    <span class="absolute inset-0 rounded-full bg-volt/30 motion-safe:animate-ping"></span>
                    <span class="relative block h-3 w-3 rounded-full border-2 border-white bg-volt shadow"></span>
                </span>
            </div>

            {{-- Weekly splits: each day against the same weekday last week --}}
            <ol class="grid grid-cols-7 border-t border-line" aria-label="{{ __('Daily revenue compared with the same day last week') }}">
                @foreach ($revenue['splits'] as $split)
                    <li class="flex flex-col items-center gap-1 border-line px-1 py-4 text-center [&:not(:first-child)]:border-l {{ $loop->last ? 'bg-volt-soft/60' : '' }}">
                        <span class="font-mono text-[10px] uppercase tracking-widest {{ $loop->last ? 'text-volt' : 'text-ink/45' }}">
                            {{ $loop->last ? __('Today') : $split['day']->isoFormat('ddd') }}
                        </span>
                        <span class="font-mono text-sm font-medium">{{ $split['label'] }}</span>
                        <x-admin.change :value="$split['change']" suffix="%" size="xs" />
                    </li>
                @endforeach
            </ol>
            </div>
            </div>
        </section>

        {{-- Needs attention --}}
        <section class="flex flex-col rounded-2xl border border-line bg-white p-6" aria-labelledby="attention-heading">
            <h2 id="attention-heading" class="text-sm font-medium text-ink/55">{{ __('Needs attention') }}</h2>
            <ul class="mt-4 flex-1 divide-y divide-line">
                @foreach ($this->attention as $item)
                    <li class="flex items-center gap-4 py-4 first:pt-0">
                        <span class="font-display text-3xl font-semibold tabular-nums {{ $item['urgent'] ? 'text-coral' : 'text-ink' }}">{{ $item['count'] }}</span>
                        <div class="min-w-0">
                            <p class="font-medium">{{ __($item['label']) }}</p>
                            <p class="text-sm text-ink/50">{{ __($item['detail']) }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 rounded-xl bg-mist px-4 py-3 text-xs text-ink/55">
                {{ __('Start with orders to ship: customers see a shipping date at checkout.') }}
            </p>
        </section>
    </div>

    {{-- KPIs --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->kpis as $kpi)
            <div class="rounded-2xl border border-line bg-white p-5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm text-ink/55">{{ $kpi['label'] }}</p>
                    @if ($kpi['live'])
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-pine/10 px-2 py-0.5 text-[11px] font-medium text-pine">
                            <span class="h-1.5 w-1.5 rounded-full bg-pine" aria-hidden="true"></span>{{ __('Live') }}
                        </span>
                    @endif
                </div>
                <p class="mt-2 font-display text-3xl font-semibold tracking-tight tabular-nums">{{ $kpi['value'] }}</p>
                <div class="mt-1 text-sm">
                    @isset($kpi['change'])
                        <x-admin.change :value="$kpi['change']" :suffix="($kpi['changeUnit'] ?? '%').' vs last week'" />
                    @else
                        <span class="text-ink/50">{{ $kpi['note'] ?? '' }}</span>
                    @endisset
                </div>
            </div>
        @endforeach
    </div>

    {{-- Orders + products/customers --}}
    <div class="grid gap-6 lg:grid-cols-3">

        <section class="rounded-2xl border border-line bg-white lg:col-span-2" aria-labelledby="orders-heading">
            <div class="flex items-center justify-between px-6 pt-6">
                <h2 id="orders-heading" class="font-display text-lg font-semibold">{{ __('Recent orders') }}</h2>
                <span class="text-xs text-ink/45">{{ __('Newest first') }}</span>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="border-y border-line bg-mist/60 text-left text-xs uppercase tracking-wider text-ink/45">
                            <th scope="col" class="px-6 py-2.5 font-medium">{{ __('Order') }}</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">{{ __('Customer') }}</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">{{ __('Status') }}</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">{{ __('Items') }}</th>
                            <th scope="col" class="px-6 py-2.5 text-right font-medium">{{ __('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($this->recentOrders as $order)
                            <tr wire:key="order-{{ $order['number'] }}" class="hover:bg-mist/50">
                                <td class="px-6 py-3">
                                    <span class="font-mono font-medium">#{{ $order['number'] }}</span>
                                    <span class="block text-xs text-ink/45">{{ $order['placed'] }}</span>
                                </td>
                                <td class="px-3 py-3">{{ $order['customer'] }}</td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusStyles[$order['status']] ?? 'bg-ink/5 text-ink/70' }}">{{ __($order['status']) }}</span>
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums text-ink/60">{{ $order['items'] }}</td>
                                <td class="px-6 py-3 text-right font-mono font-medium">{{ $order['totalLabel'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="space-y-6">
            <section class="rounded-2xl border border-line bg-white p-6" aria-labelledby="products-heading">
                <div class="flex items-center justify-between">
                    <h2 id="products-heading" class="font-display text-lg font-semibold">{{ __('Best sellers') }}</h2>
                    <span class="text-xs text-ink/45">{{ __('Units, 7 days') }}</span>
                </div>
                <ol class="mt-4 space-y-4">
                    @foreach ($this->topProducts as $product)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <p class="truncate font-medium">{{ $product['name'] }}</p>
                                <p class="shrink-0 font-mono tabular-nums">{{ $product['units'] }}</p>
                            </div>
                            <div class="mt-1.5 flex items-center gap-3">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-mist">
                                    <div class="h-full rounded-full {{ $loop->first ? 'bg-volt' : 'bg-volt/40' }}" style="width: {{ $product['share'] }}%"></div>
                                </div>
                                <span class="w-16 shrink-0 text-right text-xs text-ink/45">{{ $product['revenueLabel'] }}</span>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>

            <section class="rounded-2xl border border-line bg-white p-6" aria-labelledby="customers-heading">
                <div class="flex items-center justify-between">
                    <h2 id="customers-heading" class="font-display text-lg font-semibold">{{ __('New customers') }}</h2>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-pine/10 px-2 py-0.5 text-[11px] font-medium text-pine">
                        <span class="h-1.5 w-1.5 rounded-full bg-pine" aria-hidden="true"></span>{{ __('Live') }}
                    </span>
                </div>

                @if ($this->recentCustomers->isEmpty())
                    <p class="mt-4 text-sm text-ink/55">{{ __('No customers yet. New sign-ups from the register page will appear here.') }}</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($this->recentCustomers as $customer)
                            <li wire:key="customer-{{ $customer->id }}" class="flex items-center gap-3">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-mist font-display text-sm font-semibold text-ink/70">
                                    {{ mb_strtoupper(mb_substr($customer->name, 0, 1)) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium">{{ $customer->name }}</p>
                                    <p class="truncate text-xs text-ink/50">{{ $customer->email }}</p>
                                </div>
                                <span class="shrink-0 text-xs text-ink/45">{{ $customer->created_at?->diffForHumans(short: true) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
