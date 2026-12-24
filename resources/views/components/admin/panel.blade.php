@props(['title', 'note' => null])

<section {{ $attributes->merge(['class' => 'rounded-2xl border border-line bg-white p-5 sm:p-6']) }}>
    <h2 class="font-display text-lg font-semibold">{{ $title }}</h2>
    @if ($note)
        <p class="mt-0.5 text-sm text-ink/55">{{ $note }}</p>
    @endif
    <div class="mt-5">{{ $slot }}</div>
</section>
