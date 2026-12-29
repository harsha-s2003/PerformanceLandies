<?php

namespace App\Livewire\Admin\Products\Concerns;

use App\Models\Product;
use App\Models\ProductAttribute;
use Closure;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Specification attributes (ENGINE, MODEL, ...). Called "specs" in the
 * component because Livewire views reserve the name $attributes.
 */
trait ManagesProductAttributes
{
    /** @var array<string, array{name: string, values: array<int, string>, visible: bool, global: bool}> */
    public array $specs = [];

    /** @var array<string, int> Row key => id, for attributes that are already saved. */
    #[Locked]
    public array $specIds = [];

    /** @var array<int, int> Saved attribute ids to delete on save. */
    #[Locked]
    public array $removedSpecs = [];

    protected function loadSpecs(?Product $product): void
    {
        foreach ($product->productAttributes ?? [] as $attribute) {
            $key = "saved{$attribute->id}";
            $this->specIds[$key] = $attribute->id;
            $this->specs[$key] = [
                'name' => $attribute->attribute_name,
                'values' => array_map(strval(...), array_values($attribute->attribute_values ?? [])),
                'visible' => $attribute->is_visible,
                'global' => $attribute->is_global,
            ];
        }

        // Always offer the standard ones; those left empty are not saved.
        $present = array_map(mb_strtoupper(...), array_column($this->specs, 'name'));

        foreach (array_diff(ProductAttribute::STANDARD, $present) as $name) {
            $this->specs[$this->newSpecKey()] = ['name' => $name, 'values' => [], 'visible' => true, 'global' => true];
        }
    }

    public function addSpec(): void
    {
        $this->specs[$this->newSpecKey()] = ['name' => '', 'values' => [], 'visible' => true, 'global' => false];
    }

    public function removeSpec(string $key): void
    {
        if (isset($this->specIds[$key])) {
            $this->removedSpecs[] = $this->specIds[$key];
        }

        unset($this->specs[$key], $this->specIds[$key]);
        $this->resetValidation();
    }

    public function moveSpec(string $key, int $by): void
    {
        $keys = array_keys($this->specs);
        $from = array_search($key, $keys, true);
        $to = $from === false ? -1 : $from + $by;

        if (! isset($keys[$to])) {
            return;
        }

        [$keys[$from], $keys[$to]] = [$keys[$to], $keys[$from]];
        $this->specs = array_replace(array_flip($keys), $this->specs);
    }

    private function newSpecKey(): string
    {
        return 'new'.Str::lower(Str::random(10));
    }

    /**
     * An unsaved standard attribute without values is just an empty offer.
     *
     * @param  array<string, mixed>  $row
     */
    private function isEmptySpec(string $key, array $row): bool
    {
        return ! isset($this->specIds[$key])
            && array_filter($row['values'] ?? []) === []
            && in_array(trim($row['name'] ?? ''), ['', ...ProductAttribute::STANDARD], true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function specRules(): array
    {
        return [
            'specs' => ['array', 'max:100'],
            'specs.*.name' => [
                'nullable', 'string', 'max:100', 'distinct:ignore_case',
                function (string $attribute, mixed $value, Closure $fail) {
                    $key = explode('.', $attribute)[1];

                    if (! isset($this->specIds[$key]) && ! $this->isEmptySpec($key, $this->specs[$key]) && array_filter($this->specs[$key]['values'] ?? []) === []) {
                        $fail(__('Add at least one value, or remove this attribute.'));
                    }
                },
            ],
            'specs.*.values' => [
                'array', 'max:200',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (trim($this->specs[explode('.', $attribute)[1]]['name'] ?? '') === '' && array_filter((array) $value) !== []) {
                        $fail(__('Give this attribute a name.'));
                    }
                },
            ],
            'specs.*.values.*' => ['string', 'max:255'],
            'specs.*.visible' => ['boolean'],
            'specs.*.global' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function specData(): array
    {
        $rows = [];

        foreach ($this->specs as $key => $row) {
            if ($this->isEmptySpec($key, $row)) {
                continue;
            }

            $values = array_values(array_unique(array_filter(array_map(trim(...), $row['values']), fn ($v) => $v !== '')));

            $rows[] = [
                'id' => $this->specIds[$key] ?? null,
                'attribute_name' => trim($row['name']),
                'attribute_values' => $values ?: null,
                'is_visible' => (bool) $row['visible'],
                'is_global' => (bool) $row['global'],
            ];
        }

        return ['rows' => $rows, 'removed' => $this->removedSpecs];
    }
}
