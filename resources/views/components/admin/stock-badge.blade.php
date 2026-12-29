@props(['inventory'])

@if ($inventory)
    @php
        [$text, $style] = match (true) {
            $inventory->isLow() => [__('Low stock'), 'bg-volt-soft text-volt'],
            $inventory->stock_status === App\Enums\StockStatus::InStock => [$inventory->stock_status->label(), 'bg-pine/10 text-pine'],
            default => [$inventory->stock_status->label(), 'bg-coral/10 text-coral'],
        };
    @endphp
    <span {{ $attributes->merge(['class' => "whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium $style"]) }}>{{ $text }}</span>
@else
    <span class="text-ink/45">—</span>
@endif
