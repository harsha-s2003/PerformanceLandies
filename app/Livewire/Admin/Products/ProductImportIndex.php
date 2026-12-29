<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Jobs\RunProductImport;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\ProductImport;
use App\Services\ProductImport\ProductImporter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Import products')]
class ProductImportIndex extends Component
{
    use AuthorizesCatalog, WithFileUploads, WithPagination;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $mode = 'upsert';

    public bool $createMissing = true;

    public bool $clearBlanks = false;

    /** Ticked to import a file that was already imported. */
    public bool $again = false;

    public bool $askAgain = false;

    public function updatedFile(): void
    {
        $this->reset('again', 'askAgain');
        $this->validateOnly('file');
    }

    /**
     * Keep the file and check it in the background. Nothing is imported
     * until the admin has seen the result and confirms.
     */
    public function check(): void
    {
        $this->validate();

        $hash = hash_file('sha256', $this->file->getRealPath());

        $earlier = ProductImport::where('file_hash', $hash)
            ->whereNotIn('status', [ImportStatus::Failed, ImportStatus::Cancelled])
            ->latest('id')->first();

        if ($earlier && $earlier->status !== ImportStatus::Completed) {
            session()->flash('catalog-error', __('This file was already uploaded. Continue here, or cancel it first.'));
            $this->redirectRoute('admin.products.import.show', $earlier);

            return;
        }

        if ($earlier && ! $this->again) {
            $this->askAgain = true;
            $this->addError('again', __('This same file was imported on :date. Tick the box if you want to import it again.', [
                'date' => $earlier->finished_at?->format('d M Y, H:i'),
            ]));

            return;
        }

        $extension = strtolower($this->file->getClientOriginalExtension());

        $import = ProductImport::create([
            'user_id' => auth()->id(),
            'file_name' => Str::limit($this->file->getClientOriginalName(), 250, ''),
            'file_path' => $this->file->storeAs('product-imports', Str::random(40).'.'.$extension, ProductImporter::DISK),
            'file_hash' => $hash,
            'mode' => $this->mode,
            'create_missing' => $this->createMissing,
            'clear_blanks' => $this->clearBlanks,
            'status' => ImportStatus::Reading,
        ]);

        RunProductImport::dispatch($import->id);

        $this->redirectRoute('admin.products.import.show', $import);
    }

    /**
     * Only the name is checked here. What is inside is checked when the file
     * is opened: a CSV full of HTML descriptions does not look like a CSV.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:51200'],
            'mode' => ['required', Rule::enum(ImportMode::class)],
            'createMissing' => ['boolean'],
            'clearBlanks' => ['boolean'],
            'again' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'file.required' => __('Choose a file first.'),
            'file.extensions' => __('Choose an Excel (.xlsx) or CSV (.csv) file.'),
            'file.max' => __('The file can be up to 50 MB.'),
        ];
    }

    public function render(): View
    {
        return view('livewire.admin.products.product-import-index', [
            'modes' => ImportMode::cases(),
            'imports' => ProductImport::with('user:id,name')
                ->withCount([
                    'rows as imported_count' => fn ($q) => $q->where('status', 'imported'),
                    'rows as failed_count' => fn ($q) => $q->whereIn('status', ['invalid', 'failed']),
                    'rows as skipped_count' => fn ($q) => $q->where('status', 'skipped'),
                ])
                ->latest('id')
                ->paginate(10),
        ]);
    }
}
