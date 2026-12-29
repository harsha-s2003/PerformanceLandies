<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ImportStatus;
use App\Jobs\RunProductImport;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\ProductImport;
use App\Services\ProductImport\ProductColumns;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One import from beginning to end: checking, preview, progress and report.
 */
#[Layout('layouts.admin')]
#[Title('Import products')]
class ProductImportShow extends Component
{
    use AuthorizesCatalog, WithPagination;

    /** With no sign of work for this long, the worker is probably not running. */
    private const QUIET_SECONDS = 20;

    #[Locked]
    public ProductImport $import;

    /** problems, valid, or blank for all rows. */
    #[Url(except: '')]
    public string $show = '';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function confirm(): void
    {
        $busy = ProductImport::whereKeyNot($this->import->id)
            ->whereIn('status', [ImportStatus::Importing, ImportStatus::Pictures])->exists();

        if ($busy) {
            session()->now('catalog-error', __('Another import is still running. Wait until it is finished.'));

            return;
        }

        if ($this->import->rows()->where('status', 'valid')->doesntExist()) {
            session()->now('catalog-error', __('There is nothing to import in this file.'));

            return;
        }

        $this->move([ImportStatus::Ready], ['status' => ImportStatus::Importing]);
    }

    public function cancel(): void
    {
        $this->move(
            [ImportStatus::Reading, ImportStatus::Checking, ImportStatus::Ready, ImportStatus::Importing, ImportStatus::Pictures],
            ['status' => ImportStatus::Cancelled, 'finished_at' => now()],
            run: false,
        );
    }

    /**
     * Go on with an import that stopped because of a system error.
     */
    public function continue(): void
    {
        if ($this->import->canContinue()) {
            $this->move([ImportStatus::Failed], [
                'status' => ImportStatus::from($this->import->summary['stopped_at'] ?? 'checking'),
                'error' => null,
                'finished_at' => null,
            ]);
        }
    }

    /**
     * Try the pictures that are still missing once more.
     */
    public function getPictures(): void
    {
        $this->move([ImportStatus::Completed], [
            'status' => ImportStatus::Pictures,
            'pictures_total' => $this->import->missingPictures()->count(),
            'pictures_done' => 0,
            'pictures_failed' => 0,
            'summary' => array_diff_key($this->import->summary, ['picture_cursor' => 1, 'picture_errors' => 1]),
            'finished_at' => null,
        ]);
    }

    /**
     * Change the status only if it is still what the admin saw, so a double
     * click or a second tab never starts the same work twice.
     *
     * @param  array<int, ImportStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(array $from, array $values, bool $run = true): void
    {
        if (isset($values['summary'])) {
            $values['summary'] = json_encode($values['summary']);
        }

        $moved = ProductImport::whereKey($this->import->id)->whereIn('status', $from)->update($values);
        $this->import->refresh();

        if ($moved && $run) {
            RunProductImport::dispatch($this->import->id);
        }
    }

    /**
     * Which column goes where, with the first value found in the file.
     *
     * @return array<int, array{sheet: string, header: string, field: string|null, example: string}>
     */
    private function mapping(): array
    {
        $mapping = [];

        foreach ($this->import->summary['sheets'] ?? [] as $sheet => $details) {
            $samples = $this->import->rows()->where('sheet', $sheet)->orderBy('id')->limit(200)->get(['id', 'raw'])->pluck('raw');

            foreach ($details['map'] as $header => $field) {
                if (in_array($header, ProductColumns::REPORT, true)) {
                    continue;
                }

                $mapping[] = [
                    'sheet' => $sheet,
                    'header' => $header,
                    'field' => $this->fieldName($sheet, $field),
                    'example' => mb_strimwidth(strip_tags($samples->first(fn (array $raw) => isset($raw[$header]))[$header] ?? ''), 0, 70, '…'),
                ];
            }
        }

        return $mapping;
    }

    private function fieldName(string $sheet, ?string $field): ?string
    {
        return match (true) {
            $field === null => null,
            str_starts_with($field, 'woo:') => __('Attribute').' '.str_replace(':', ' ', substr($field, 4)),
            str_starts_with($field, 'attr:') => __('Attribute').' '.substr($field, 5),
            str_starts_with($field, 'description:') => __('Description'),
            default => ProductColumns::header($sheet, $field),
        };
    }

    public function render(): View
    {
        $import = $this->import;
        $counts = $import->counts();
        $ready = in_array($import->status, [ImportStatus::Ready, ImportStatus::Importing, ImportStatus::Pictures, ImportStatus::Completed, ImportStatus::Failed, ImportStatus::Cancelled], true);

        [$done, $total] = match ($import->status) {
            ImportStatus::Checking => [$import->checked_rows, $import->total_rows],
            ImportStatus::Importing => [$import->processed_rows, $counts['valid']],
            ImportStatus::Pictures => [$import->pictures_done + $import->pictures_failed, $import->pictures_total],
            default => [0, 0],
        };

        return view('livewire.admin.products.product-import-show', [
            'counts' => $counts,
            'done' => $done,
            'total' => $total,
            'quiet' => $import->status->isWorking() && $import->updated_at->diffInSeconds(now()) > self::QUIET_SECONDS,
            'mapping' => $ready ? $this->mapping() : [],
            'missingPictures' => $import->status === ImportStatus::Completed ? $import->missingPictures()->count() : 0,
            'rows' => $ready
                ? $import->rows()
                    ->select(['id', 'sheet', 'row_number', 'sku', 'item', 'name', 'action', 'status', 'errors', 'warnings', 'product_id'])
                    ->when($this->show === 'problems', fn ($q) => $q->whereIn('status', ['invalid', 'failed', 'skipped']))
                    ->when($this->show === 'valid', fn ($q) => $q->whereIn('status', ['valid', 'imported']))
                    ->orderBy('id')->paginate(25)
                : null,
        ]);
    }
}
