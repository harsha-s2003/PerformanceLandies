@php use App\Support\Money; @endphp

<div class="mx-auto max-w-7xl space-y-6">

    {{-- Page heading --}}
    <div class="flex flex-wrap items-end justify-between gap-4 motion-safe:animate-rise">
        <div>
            <p class="text-sm text-ink/55">{{ $greeting }}, {{ str(auth()->user()->name)->before(' ') }}</p>
            <h1 class="font-display text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Store overview') }}</h1>
        </div>
        <a href="{{ route('admin.products.create') }}" class="admin-btn">{{ __('Add product') }}</a>
    </div>

    {{-- KPIs --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->kpis as $kpi)
            <div class="rounded-2xl border border-line bg-white p-5">
                <p class="text-sm text-ink/55">{{ $kpi['label'] }}</p>
                <p class="mt-2 font-display text-3xl font-semibold tracking-tight tabular-nums">
                    @if ($kpi['url'])
                        <a href="{{ $kpi['url'] }}" class="rounded hover:text-volt focus:outline-none focus-visible:ring-2 focus-visible:ring-volt">{{ number_format($kpi['value']) }}</a>
                    @else
                        {{ number_format($kpi['value']) }}
                    @endif
                </p>
                <p class="mt-1 text-sm text-ink/50">{{ $kpi['note'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Categories + needs attention --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="min-w-0 rounded-2xl border border-line bg-white p-6 lg:col-span-2" aria-labelledby="categories-heading">
            <div class="flex items-center justify-between">
                <h2 id="categories-heading" class="font-display text-lg font-semibold">{{ __('Products by category') }}</h2>
                <a href="{{ route('admin.categories.index') }}" class="admin-link">{{ __('All categories') }}</a>
            </div>
            @php $most = max(1, (int) $this->topCategories->max('products_count')); @endphp
            <ol class="mt-5 space-y-4">
                @forelse ($this->topCategories as $category)
                    <li wire:key="category-{{ $category->id }}">
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <a href="{{ route('admin.products.index', ['category' => $category->id]) }}" class="truncate font-medium hover:underline">{{ $category->name }}</a>
                            <p class="shrink-0 font-mono tabular-nums">{{ number_format($category->products_count) }}</p>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-mist">
                            <div class="h-full rounded-full {{ $loop->first ? 'bg-volt' : 'bg-volt/40' }}" style="width: {{ round($category->products_count / $most * 100) }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-ink/55">{{ __('No categories yet.') }} <a href="{{ route('admin.categories.create') }}" class="admin-link">{{ __('Add a category') }}</a></li>
                @endforelse
            </ol>
        </section>

        <section class="min-w-0 rounded-2xl border border-line bg-white p-6" aria-labelledby="attention-heading">
            <h2 id="attention-heading" class="font-display text-lg font-semibold">{{ __('Needs attention') }}</h2>
            <ul class="mt-4 divide-y divide-line">
                @foreach ($this->attention as $item)
                    <li>
                        <a href="{{ $item['url'] }}" class="group flex items-center gap-4 rounded py-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-volt">
                            <span class="min-w-[2.5rem] font-display text-3xl font-semibold tabular-nums {{ $item['urgent'] && $item['count'] ? 'text-coral' : 'text-ink' }}">{{ number_format($item['count']) }}</span>
                            <span class="min-w-0">
                                <span class="block font-medium group-hover:underline">{{ $item['label'] }}</span>
                                <span class="block text-sm text-ink/50">{{ $item['detail'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- Newest products + customers --}}
    <div class="grid items-start gap-6 lg:grid-cols-3">
        <section class="min-w-0 rounded-2xl border border-line bg-white lg:col-span-2" aria-labelledby="recent-heading">
            <div class="flex items-center justify-between px-6 pt-6">
                <h2 id="recent-heading" class="font-display text-lg font-semibold">{{ __('Newest products') }}</h2>
                <a href="{{ route('admin.products.index') }}" class="admin-link">{{ __('All products') }}</a>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="border-y border-line bg-mist/60 text-left text-xs uppercase tracking-wider text-ink/45">
                            <th scope="col" class="px-6 py-2.5 font-medium">{{ __('Product') }}</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">{{ __('Category') }}</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">{{ __('Stock') }}</th>
                            <th scope="col" class="px-6 py-2.5 text-right font-medium">{{ __('Price') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($this->recentProducts as $product)
                            <tr wire:key="product-{{ $product->id }}" class="hover:bg-mist/50">
                                <td class="px-6 py-3">
                                    <a href="{{ route('admin.products.show', $product) }}" class="font-medium hover:underline">{{ $product->name }}</a>
                                    <span class="block text-xs text-ink/45">{{ $product->created_at?->diffForHumans(short: true) }}</span>
                                </td>
                                <td class="px-3 py-3">{{ $product->categories->first()?->name ?? '—' }}</td>
                                <td class="px-3 py-3"><x-admin.stock-badge :inventory="$product->inventory" /></td>
                                <td class="px-6 py-3 text-right font-mono font-medium">{{ Money::format($product->regular_price) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-10 text-center text-ink/55">{{ __('No products yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="min-w-0 rounded-2xl border border-line bg-white p-6" aria-labelledby="customers-heading">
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
