@php
    use App\Enums\ImportStatus;

    $status = $import->status;
    $summary = $import->summary ?? [];
    $problems = $counts['invalid'] + $counts['failed'] + $counts['skipped'];
    $lists = array_filter([
        __('New categories') => $summary['new_categories'] ?? [],
        __('New subcategories') => $summary['new_subcategories'] ?? [],
        __('New brands') => $summary['new_brands'] ?? [],
        __('New tags') => $summary['new_tags'] ?? [],
    ]);
@endphp

<div class="mx-auto max-w-7xl space-y-6" @if ($status->isWorking()) wire:poll.2s @endif>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('admin.products.import') }}" class="admin-link">{{ __('All imports') }}</a>
            <h1 class="mt-1 break-words font-display text-2xl font-semibold tracking-tight sm:text-3xl">{{ $import->file_name }}</h1>
            <p class="mt-1 text-sm text-ink/55">{{ __($status->label()) }} · {{ __($import->mode->label()) }}@if (($summary['format'] ?? '') === 'woocommerce') · {{ __('WooCommerce file') }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-3">
            @if ($problems && ! $status->isWorking())
                <a href="{{ route('admin.products.import.report', $import) }}" class="admin-btn-quiet">{{ __('Download error report') }}</a>
            @endif
            @if ($status === ImportStatus::Ready)
                <button type="button" class="admin-btn-quiet" wire:click="cancel">{{ __('Cancel') }}</button>
                @if ($counts['valid'])
                    <button type="button" class="admin-btn" wire:click="confirm" wire:loading.attr="disabled"
                            wire:confirm="{{ trans_choice('Import :count valid row into your store?|Import :count valid rows into your store?', $counts['valid']) }}">{{ trans_choice('Import :count row|Import :count rows', $counts['valid']) }}</button>
                @endif
            @elseif ($status->isWorking())
                <button type="button" class="admin-btn-quiet" wire:click="cancel" wire:confirm="{{ __('Stop now? Products that are already imported stay in the store.') }}">{{ __('Stop') }}</button>
            @elseif ($import->canContinue())
                <button type="button" class="admin-btn" wire:click="continue">{{ __('Continue') }}</button>
            @endif
        </div>
    </div>

    @include('livewire.admin.partials.flash')

    @if ($import->error)
        <p class="rounded-lg border border-coral/20 bg-coral/10 px-4 py-3 text-sm text-coral" role="alert">{{ $import->error }}</p>
    @endif

    @if ($status->isWorking())
        <section class="rounded-2xl border border-line bg-white p-5" role="status">
            <div class="flex justify-between gap-4 text-sm">
                <span class="font-medium">{{ __($status->label()) }}…</span>
                @if ($total)<span class="tabular-nums text-ink/55">{{ number_format($done) }} / {{ number_format($total) }}</span>@endif
            </div>
            <div class="mt-3 h-2 overflow-hidden rounded-full bg-mist">
                <div class="h-full rounded-full bg-volt transition-all duration-500 motion-reduce:transition-none" style="width: {{ $total ? min(100, round($done / $total * 100)) : 3 }}%"></div>
            </div>
            <p class="mt-3 text-sm text-ink/55">{{ __('You can leave this page. The work goes on in the background.') }}</p>
            @if ($quiet)
                <p class="mt-3 rounded-lg bg-coral/10 px-4 py-3 text-sm text-coral">{{ __('Nothing has happened for a while. The background worker may not be running. Start it in the project folder with:') }} <code class="font-mono">php artisan queue:work</code></p>
            @endif
        </section>
    @endif

    @if ($status === ImportStatus::Completed)
        <p class="rounded-lg border border-pine/20 bg-pine/10 px-4 py-3 text-sm text-pine" role="status">
            {{ __('Import finished: :created products added, :updated products updated.', ['created' => number_format($import->created_products), 'updated' => number_format($import->updated_products)]) }}
            @if ($problems) {{ trans_choice(':count row was not imported. See the reason below.|:count rows were not imported. See the reasons below.', $problems) }} @endif
        </p>
    @endif

    @if ($missingPictures)
        <section class="rounded-2xl border border-line bg-white p-5 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="font-medium">{{ trans_choice(':count picture could not be downloaded.|:count pictures could not be downloaded.', $missingPictures) }}</p>
                <button type="button" class="admin-btn-quiet" wire:click="getPictures" wire:loading.attr="disabled">{{ __('Try again') }}</button>
            </div>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-ink/70">
                @foreach ($summary['picture_errors'] ?? [] as $reason => $times)<li>{{ $reason }} ({{ number_format($times) }})</li>@endforeach
            </ul>
            <p class="mt-3 text-ink/55">{{ __('The links are saved. Make the pictures reachable, or copy the WordPress “uploads” folder to storage/app/private/:folder, then try again.', ['folder' => config('catalog.image_folder')]) }}</p>
        </section>
    @endif

    @if ($rows)
        <dl class="grid grid-cols-2 overflow-hidden rounded-2xl border border-line bg-white sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                [__('Total rows'), $import->total_rows, false],
                [__('Valid rows'), $counts['valid'], false],
                [__('Invalid rows'), $counts['invalid'], true],
                [__('New products'), $counts['new'], false],
                [__('Existing products'), $counts['existing'], false],
                [__('Products to update'), $counts['to_update'], false],
                ...($status === ImportStatus::Ready ? [] : [
                    [__('Imported rows'), $counts['imported'], false],
                    [__('Failed while importing'), $counts['failed'], true],
                ]),
                ...($counts['skipped'] ? [[__('Skipped by your choice'), $counts['skipped'], false]] : []),
            ] as [$label, $number, $bad])
                <div class="border-b border-r border-line px-5 py-4">
                    <dt class="text-xs text-ink/55">{{ $label }}</dt>
                    <dd class="mt-1 font-display text-2xl font-semibold tabular-nums {{ $bad && $number ? 'text-coral' : '' }}">{{ number_format($number) }}</dd>
                </div>
            @endforeach
        </dl>

        <details class="group rounded-2xl border border-line bg-white" @if ($status === ImportStatus::Ready) open @endif wire:ignore.self>
            <summary class="cursor-pointer px-5 py-4 font-display text-lg font-semibold">{{ __('Where each column is saved') }}</summary>
            <div class="relative max-h-96 overflow-auto border-t border-line">
                <table class="w-full min-w-[44rem] text-left text-sm">
                    <thead class="sticky top-0 bg-white text-ink/55 shadow-[0_1px_0] shadow-line">
                        <tr>@foreach ([__('Column in the file'), __('Saved to'), __('Example from the file')] as $heading)<th class="px-5 py-3 font-medium">{{ $heading }}</th>@endforeach</tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($mapping as $column)
                            <tr>
                                <td class="px-5 py-2 font-medium">{{ $column['header'] }}@if (count($summary['sheets'] ?? []) > 1) <span class="font-normal text-ink/45">· {{ $column['sheet'] }}</span>@endif</td>
                                <td class="px-5 py-2">@if ($column['field']) {{ $column['field'] }} @else <span class="text-coral">{{ __('Not used') }}</span> @endif</td>
                                <td class="max-w-[24rem] break-words px-5 py-2 text-ink/55">{{ $column['example'] ?: __('(empty)') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>

        @if ($lists)
            <details class="rounded-2xl border border-line bg-white" wire:ignore.self>
                <summary class="cursor-pointer px-5 py-4 font-display text-lg font-semibold">{{ __('New names that are created') }} <span class="text-sm font-normal text-ink/55">({{ number_format(array_sum(array_map(count(...), $lists))) }})</span></summary>
                <div class="grid gap-5 border-t border-line p-5 sm:grid-cols-2">
                    @foreach ($lists as $label => $names)
                        <div>
                            <h3 class="text-sm font-medium">{{ $label }} ({{ count($names) }})</h3>
                            <p class="mt-1 max-h-48 overflow-y-auto break-words text-sm text-ink/60">{{ collect($names)->sort()->join(' · ') }}</p>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif

        <section class="overflow-hidden rounded-2xl border border-line bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 class="font-display text-lg font-semibold">{{ __('Rows') }}</h2>
                <div>
                    <label for="show" class="sr-only">{{ __('Show rows') }}</label>
                    <select id="show" class="admin-input" wire:model.live="show">
                        <option value="">{{ __('All rows') }}</option>
                        <option value="problems">{{ __('Rows with a problem') }} ({{ number_format($problems) }})</option>
                        <option value="valid">{{ __('Valid rows') }} ({{ number_format($counts['valid'] - $counts['failed']) }})</option>
                    </select>
                </div>
            </div>
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[56rem] text-left text-sm">
                    <thead class="border-b border-line text-ink/55">
                        <tr>@foreach ([__('Row'), __('SKU'), __('Name'), __('Action'), __('Result')] as $heading)<th class="px-5 py-3 font-medium">{{ $heading }}</th>@endforeach</tr>
                    </thead>
                    <tbody class="divide-y divide-line align-top">
                        @forelse ($rows as $row)
                            <tr wire:key="row-{{ $row->id }}">
                                <td class="whitespace-nowrap px-5 py-3 tabular-nums">{{ $row->row_number }}@if ($row->sheet !== 'Products')<span class="block text-xs text-ink/55">{{ $row->sheet }}</span>@endif</td>
                                <td class="max-w-[12rem] break-words px-5 py-3">{{ ($row->sheet === 'Variants' ? $row->item : $row->sku) ?? '—' }}</td>
                                <td class="max-w-[20rem] break-words px-5 py-3">
                                    @if ($row->product_id && $row->status === 'imported')
                                        <a href="{{ route('admin.products.show', $row->product_id) }}" class="admin-link">{{ $row->name ?? $row->sku }}</a>
                                    @else
                                        {{ $row->name ?? '—' }}
                                    @endif
                                </td>
                                <td class="px-5 py-3">{{ $row->action === 'update' ? __('Update') : __('Create') }}</td>
                                <td class="min-w-[18rem] px-5 py-3">
                                    <span class="font-medium {{ ['invalid' => 'text-coral', 'failed' => 'text-coral', 'imported' => 'text-pine'][$row->status] ?? '' }}">{{ ['pending' => __('Not checked'), 'valid' => __('Valid'), 'invalid' => __('Error'), 'skipped' => __('Skipped'), 'imported' => __('Imported'), 'failed' => __('Failed')][$row->status] }}</span>
                                    @foreach ($row->errors ?? [] as $message)<p class="mt-0.5 text-coral">{{ $message }}</p>@endforeach
                                    @foreach ($row->warnings ?? [] as $message)<p class="mt-0.5 text-ink/55">{{ $message }}</p>@endforeach
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-12 text-center text-ink/55">{{ __('No rows here.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rows->links('livewire.admin.partials.pagination') }}
        </section>
    @endif
</div>
