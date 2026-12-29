<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-display text-3xl font-semibold tracking-tight">{{ __('Import products') }}</h1>
        <a href="{{ route('admin.products.import.template') }}" class="admin-btn-quiet">{{ __('Download Excel template') }}</a>
    </div>

    @include('livewire.admin.partials.flash')

    <form wire:submit="check">
        <x-admin.panel :title="__('Upload a file')" :note="__('Use the Excel template, an export from this store, or a WooCommerce product CSV.')">
            <div class="space-y-6">
                <x-admin.field :label="__('File')" for="file" required :hint="__('.xlsx or .csv, up to 50 MB.')">
                    <input id="file" type="file" accept=".xlsx,.csv" wire:model="file" class="block w-full text-sm">
                    <p wire:loading wire:target="file" class="mt-1 text-sm text-ink/55">{{ __('Uploading…') }}</p>
                </x-admin.field>

                <fieldset>
                    <legend class="mb-2 text-sm font-medium">{{ __('What should the import do?') }}</legend>
                    <div class="grid gap-3 md:grid-cols-3">
                        @foreach ($modes as $option)
                            <label class="flex cursor-pointer gap-3 rounded-xl border border-line p-4 text-sm transition hover:bg-mist has-[:checked]:border-volt has-[:checked]:bg-volt-soft">
                                <input type="radio" name="mode" value="{{ $option->value }}" wire:model="mode" class="mt-0.5 border-ink/25 text-volt focus:ring-volt">
                                <span><span class="block font-medium">{{ __($option->label()) }}</span><span class="mt-0.5 block text-ink/60">{{ __($option->description()) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('mode') <p class="mt-1 text-sm text-coral" role="alert">{{ $message }}</p> @enderror
                </fieldset>

                <div class="space-y-3 text-sm">
                    <label class="flex gap-3">
                        <input type="checkbox" class="admin-check mt-0.5" wire:model="createMissing">
                        <span>{{ __('Create categories, brands and tags that do not exist yet') }}<span class="block text-ink/55">{{ __('When off, rows with an unknown name are reported as errors.') }}</span></span>
                    </label>
                    <label class="flex gap-3">
                        <input type="checkbox" class="admin-check mt-0.5" wire:model="clearBlanks">
                        <span>{{ __('Empty cells delete the old value') }}<span class="block text-ink/55">{{ __('When off, an empty cell leaves the product as it is.') }}</span></span>
                    </label>
                    @if ($askAgain)
                        <label class="flex gap-3">
                            <input type="checkbox" class="admin-check mt-0.5" wire:model="again">
                            <span>{{ __('Import this file again') }}</span>
                        </label>
                    @endif
                    @error('again') <p class="text-coral" role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center gap-4 border-t border-line pt-5">
                    <button type="submit" class="admin-btn" wire:loading.attr="disabled" wire:target="file, check">{{ __('Check file') }}</button>
                    <p class="text-sm text-ink/55">{{ __('Nothing is imported yet. You see the result first.') }}</p>
                </div>
            </div>
        </x-admin.panel>
    </form>

    <section class="overflow-hidden rounded-2xl border border-line bg-white">
        <h2 class="border-b border-line px-5 py-4 font-display text-lg font-semibold">{{ __('Import history') }}</h2>
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[56rem] text-left text-sm">
                <thead class="border-b border-line text-ink/55">
                    <tr>
                        @foreach ([__('File'), __('Date'), __('Admin'), __('Status')] as $heading)<th class="px-5 py-3 font-medium">{{ $heading }}</th>@endforeach
                        @foreach ([__('Total rows'), __('Imported'), __('With errors'), __('Skipped')] as $heading)<th class="px-3 py-3 text-right font-medium">{{ $heading }}</th>@endforeach
                        <th class="px-5 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($imports as $import)
                        <tr wire:key="import-{{ $import->id }}">
                            <td class="max-w-[18rem] break-words px-5 py-3 font-medium">{{ $import->file_name }}<span class="block text-xs font-normal text-ink/55">{{ __($import->mode->label()) }}</span></td>
                            <td class="whitespace-nowrap px-5 py-3 text-ink/70">{{ $import->created_at->format('d M Y, H:i') }}</td>
                            <td class="px-5 py-3 text-ink/70">{{ $import->user?->name ?? '—' }}</td>
                            <td class="px-5 py-3">{{ __($import->status->label()) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ number_format($import->total_rows) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ number_format($import->imported_count) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums {{ $import->failed_count ? 'text-coral' : '' }}">{{ number_format($import->failed_count) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ number_format($import->skipped_count) }}</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('admin.products.import.show', $import) }}" class="admin-link">{{ __('Open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-5 py-12 text-center text-ink/55">{{ __('No imports yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $imports->links('livewire.admin.partials.pagination') }}
    </section>
</div>
