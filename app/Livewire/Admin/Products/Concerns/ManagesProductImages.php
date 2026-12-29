<?php

namespace App\Livewire\Admin\Products\Concerns;

use App\Models\Product;
use App\Models\ProductMultiimage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Uploading, ordering and removing product images. An image is identified
 * by a key: the id of a saved image, or "new..." for one not saved yet.
 */
trait ManagesProductImages
{
    use WithFileUploads;

    public const MAX_IMAGES = 30;

    private const IMAGE_RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];

    // The two inputs below hand their files over to $newImages.

    /** @var TemporaryUploadedFile|null */
    public $mainUpload = null;

    /** @var array<int, TemporaryUploadedFile> */
    public $galleryUploads = [];

    /** @var array<string, TemporaryUploadedFile> Files waiting to be saved, by key. */
    #[Locked]
    public array $newImages = [];

    /** Key of the file chosen with the "main image" input, if still unsaved. */
    #[Locked]
    public ?string $mainKey = null;

    /** @var array<int, int> Saved image ids to delete on save. */
    #[Locked]
    public array $removedImages = [];

    /** @var array<int, string> Every image key, in display order. */
    #[Locked]
    public array $imageOrder = [];

    #[Locked]
    public string $primaryImage = '';

    /** @var array<int|string, string> Alt text, by image key. */
    public array $altTexts = [];

    protected function loadImages(Product $product): void
    {
        foreach ($product->images as $image) {
            $this->imageOrder[] = (string) $image->id;
            $this->altTexts[$image->id] = (string) $image->alt_text;

            if ($image->is_primary) {
                $this->primaryImage = (string) $image->id;
            }
        }

        $this->ensurePrimaryImage();
    }

    /**
     * Saved images that are not marked for removal, by id.
     *
     * @return Collection<int, ProductMultiimage>
     */
    #[Computed]
    public function savedImages(): Collection
    {
        return $this->product
            ? $this->product->images()->whereKeyNot($this->removedImages)->get()->keyBy('id')
            : new Collection;
    }

    public function updatedMainUpload(): void
    {
        $file = $this->mainUpload;
        $this->mainUpload = null;
        $this->resetValidation('mainUpload');

        if (! $file) {
            return;
        }

        // Choosing another main image replaces the previous unsaved choice.
        $replaces = $this->mainKey;
        $key = $this->stageImage($file, 'mainUpload', $replaces ? 1 : 0);

        if ($key) {
            if ($replaces) {
                $this->removeImage($replaces);
            }

            $this->mainKey = $key;
            $this->primaryImage = $key;
            $this->sortImages($key, 0);
        }
    }

    public function updatedGalleryUploads(): void
    {
        $files = $this->galleryUploads;
        $this->galleryUploads = [];
        $this->resetValidation('galleryUploads');

        foreach ($files as $file) {
            $this->stageImage($file, 'galleryUploads');
        }

        $this->ensurePrimaryImage();
    }

    public function makePrimary(string $key): void
    {
        if (in_array($key, $this->imageOrder, true)) {
            $this->primaryImage = $key;
        }
    }

    /**
     * Move an image to a position, counted from 0.
     */
    public function sortImages(string $key, int $position): void
    {
        if (! in_array($key, $this->imageOrder, true)) {
            return;
        }

        $order = array_values(array_diff($this->imageOrder, [$key]));
        array_splice($order, max(0, $position), 0, [$key]);
        $this->imageOrder = $order;
    }

    public function moveImage(string $key, int $by): void
    {
        $position = array_search($key, $this->imageOrder, true);

        if ($position !== false) {
            $this->sortImages($key, $position + $by);
        }
    }

    public function removeImage(string $key): void
    {
        if (! in_array($key, $this->imageOrder, true)) {
            return;
        }

        if (! isset($this->newImages[$key])) {
            $this->removedImages[] = (int) $key;
            unset($this->savedImages);
        }

        unset($this->newImages[$key], $this->altTexts[$key]);
        $this->imageOrder = array_values(array_diff($this->imageOrder, [$key]));

        if ($this->mainKey === $key) {
            $this->mainKey = null;
        }

        $this->ensurePrimaryImage();
    }

    /**
     * Check one uploaded file and add it to the images waiting to be saved.
     * A bad file is reported and skipped; the good ones are kept.
     */
    private function stageImage(TemporaryUploadedFile $file, string $field, int $freeing = 0): ?string
    {
        $name = $file->getClientOriginalName();

        if (count($this->imageOrder) - $freeing >= self::MAX_IMAGES) {
            $this->addError($field, __(':name was not added: a product can have up to :max images.', [
                'name' => $name, 'max' => self::MAX_IMAGES,
            ]));

            return null;
        }

        $validator = Validator::make(['file' => $file], ['file' => self::IMAGE_RULES], [], ['file' => $name]);

        if ($validator->fails()) {
            $this->addError($field, $validator->errors()->first());

            return null;
        }

        $key = 'new'.Str::lower(Str::random(10));
        $this->newImages[$key] = $file;
        $this->altTexts[$key] = '';
        $this->imageOrder[] = $key;

        return $key;
    }

    private function ensurePrimaryImage(): void
    {
        if (! in_array($this->primaryImage, $this->imageOrder, true)) {
            $this->primaryImage = $this->imageOrder[0] ?? '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function imageRules(): array
    {
        return [
            'newImages' => ['array'],
            'newImages.*' => self::IMAGE_RULES,
            'altTexts' => ['array'],
            'altTexts.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function imageData(): array
    {
        return [
            'new' => $this->newImages,
            'alt_texts' => array_map($this->nullIfBlank(...), $this->altTexts),
            'removed' => $this->removedImages,
            'order' => $this->imageOrder,
            'primary' => $this->primaryImage,
        ];
    }
}
