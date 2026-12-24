@props(['label', 'for', 'error' => null, 'hint' => null, 'required' => false])

<div {{ $attributes }}>
    <label for="{{ $for }}" class="mb-1.5 block text-sm font-medium">
        {{ $label }}@if ($required)<span class="text-coral" aria-hidden="true"> *</span>@endif
    </label>
    {{ $slot }}
    @if ($hint)
        <p class="mt-1 text-xs text-ink/55">{{ $hint }}</p>
    @endif
    @error($error ?? $for)
        <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p>
    @enderror
</div>
