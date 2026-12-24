@props(['value', 'suffix' => '%', 'size' => 'sm'])

{{-- Up/down change indicator: pine for gains, coral for drops. --}}
@php
    $up = $value > 0;
    $down = $value < 0;
@endphp

<span {{ $attributes->class([
    'inline-flex items-center gap-0.5 font-medium tabular-nums',
    'text-xs' => $size === 'xs',
    'text-sm' => $size === 'sm',
    'text-pine' => $up,
    'text-coral' => $down,
    'text-ink/45' => ! $up && ! $down,
]) }}>
    <span aria-hidden="true">{{ $up ? '▲' : ($down ? '▼' : '–') }}</span>
    <span class="sr-only">{{ $up ? __('Up') : ($down ? __('Down') : __('No change')) }}</span>
    {{ $up ? '+' : '' }}{{ rtrim(rtrim(number_format($value, 1), '0'), '.') }}{{ $suffix }}
</span>
