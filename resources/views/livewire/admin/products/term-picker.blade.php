<div>
    <label for="{{ $type }}Search" class="mb-1.5 block text-sm font-medium">{{ $label }}</label>
    @if ($chosen)
        <ul class="mb-3 flex flex-wrap gap-2">
            @foreach ($chosen as $index => $term)
                <li wire:key="{{ $type }}-{{ $term['name'] }}" class="inline-flex items-center gap-1.5 rounded-full bg-volt-soft py-1 pl-3 pr-2 text-sm text-volt">
                    {{ $term['name'] }}@if ($term['id'] === null) <span class="text-xs opacity-70">({{ __('new') }})</span>@endif
                    <button type="button" class="rounded-full px-1 hover:text-coral focus:outline-none focus-visible:ring-2 focus-visible:ring-volt" wire:click="removeTerm('{{ $type }}', {{ $index }})" aria-label="{{ __('Remove :name', ['name' => $term['name']]) }}">&times;</button>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="flex gap-2">
        <input id="{{ $type }}Search" type="text" autocomplete="off" class="admin-input" placeholder="{{ __('Search or type a new one') }}"
               wire:model.live.debounce.300ms="{{ $type }}Search" wire:keydown.enter.prevent="addTerm('{{ $type }}')">
        <button type="button" class="admin-btn-quiet" wire:click="addTerm('{{ $type }}')">{{ __('Add') }}</button>
    </div>
    @error($type.'Search') <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($this->termSuggestions($type) as $term)
            <button type="button" wire:key="{{ $type }}-option-{{ $term->id }}" wire:click="selectTerm('{{ $type }}', {{ $term->id }})"
                    class="rounded-full border border-line px-3 py-1 text-sm hover:border-volt hover:text-volt focus:outline-none focus-visible:ring-2 focus-visible:ring-volt">+ {{ $term->name }}</button>
        @endforeach
    </div>
</div>
