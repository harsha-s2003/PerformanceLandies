<?php

namespace App\Livewire\Concerns;

use App\Support\UniqueSlug;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;
use Throwable;

/**
 * Fields and saving shared by the category form and the subcategory form.
 * Both tables have the same columns apart from `category_id`.
 */
trait ManagesCategoryFields
{
    use WithFileUploads;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $meta_title = '';

    public string $meta_description = '';

    public string $meta_keywords = '';

    public bool $status = true;

    public string $sort_order = '0';

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    /** Path of the image already saved for this record. */
    #[Locked]
    public ?string $savedImage = null;

    /** True once the slug was typed by hand, so the name stops changing it. */
    #[Locked]
    public bool $slugEdited = false;

    /** Rows (including deleted ones) this record's slug must not clash with. */
    abstract protected function slugQuery(): Builder;

    abstract protected function slugRule(): Unique;

    abstract protected function recordId(): ?int;

    protected function fillFrom(Model $record): void
    {
        foreach (['name', 'slug', 'description', 'meta_title', 'meta_description', 'meta_keywords', 'sort_order'] as $field) {
            $this->{$field} = (string) $record->{$field};
        }

        $this->status = $record->status;
        $this->savedImage = $record->image;
        $this->slugEdited = true;
    }

    public function updatedName(): void
    {
        if (! $this->slugEdited) {
            $this->slug = UniqueSlug::make($this->slugQuery(), $this->name, $this->recordId());
        }
    }

    public function updatedSlug(): void
    {
        $this->slug = Str::slug($this->slug);
        $this->slugEdited = $this->slug !== '';
        $this->updatedName();
    }

    public function updatedImage(): void
    {
        try {
            $this->validateOnly('image');
        } catch (ValidationException $e) {
            $this->image = null;

            throw $e;
        }
    }

    public function removeImage(): void
    {
        // First click drops a new upload, the next one the saved image.
        if ($this->image) {
            $this->image = null;
        } else {
            $this->savedImage = null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $this->slugRule()],
            'description' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'meta_keywords' => ['nullable', 'string', 'max:1000'],
            'status' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'slug.unique' => __('This slug is already used, possibly by a deleted record. Choose another one.'),
            'slug.regex' => __('Use only lowercase letters, numbers and single dashes.'),
        ];
    }

    /**
     * Validate, store the image, then run $persist with the column values.
     * If saving fails, the newly stored image is removed again.
     *
     * @param  Closure(array<string, mixed>): mixed  $persist
     */
    protected function saveFields(Closure $persist, ?string $previousImage): void
    {
        if ($this->slug === '') {
            $this->slug = UniqueSlug::make($this->slugQuery(), $this->name, $this->recordId());
        }

        $data = $this->validate();

        foreach (['description', 'meta_title', 'meta_description', 'meta_keywords'] as $field) {
            $data[$field] = trim((string) $data[$field]) === '' ? null : $data[$field];
        }

        $newImage = null;

        try {
            if ($this->image) {
                $newImage = $this->image->store('categories', 'public')
                    ?: throw new RuntimeException('The image could not be stored.');
            }

            $data['image'] = $newImage ?? $this->savedImage;

            $persist($data);
        } catch (Throwable $e) {
            if ($newImage) {
                Storage::disk('public')->delete($newImage);
            }

            // Someone else took the slug between validation and saving.
            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => $this->messages()['slug.unique']]);
            }

            throw $e;
        }

        if ($previousImage && $previousImage !== $data['image']) {
            Storage::disk('public')->delete($previousImage);
        }
    }
}
