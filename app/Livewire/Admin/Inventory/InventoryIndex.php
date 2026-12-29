<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\StockStatus;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Inventory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Inventory')]
class InventoryIndex extends Component
{
    use AuthorizesCatalog, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** in_stock, out_of_stock or low. */
    #[Url(except: '')]
    public string $stock = '';

    /** The stock record open for editing. */
    #[Locked]
    public ?int $editingId = null;

    public bool $manage_stock = false;

    public string $stock_quantity = '';

    public string $stock_status = 'in_stock';

    public string $low_stock_threshold = '';

    public bool $backorders_allowed = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStock(): void
    {
        $this->resetPage();
    }

    public function edit(int $id): void
    {
        $inventory = Inventory::whereHas('product')->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $inventory->id;
        $this->manage_stock = $inventory->manage_stock;
        $this->stock_quantity = (string) $inventory->stock_quantity;
        $this->stock_status = $inventory->stock_status->value;
        $this->low_stock_threshold = (string) $inventory->low_stock_threshold;
        $this->backorders_allowed = $inventory->backorders_allowed;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'manage_stock', 'stock_quantity', 'stock_status', 'low_stock_threshold', 'backorders_allowed');
        $this->resetValidation();
    }

    public function save(): void
    {
        $inventory = Inventory::whereHas('product')->with('product')->findOrFail($this->editingId);

        $data = $this->validate([
            'manage_stock' => ['boolean'],
            'stock_quantity' => [Rule::requiredIf($this->manage_stock), 'nullable', 'integer', 'min:0', 'max:2000000000'],
            'stock_status' => ['required', Rule::enum(StockStatus::class)],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'backorders_allowed' => ['boolean'],
        ], attributes: ['low_stock_threshold' => __('low stock amount')]);

        $inventory->update(array_map(fn ($value) => $value === '' ? null : $value, $data));

        $this->cancel();
        session()->now('catalog-status', __('Stock of ":name" saved.', ['name' => $inventory->product->name]));
    }

    public function render(): View
    {
        return view('livewire.admin.inventory.inventory-index', [
            'inventories' => Inventory::query()
                ->whereHas('product')
                ->when(trim($this->search) !== '', fn (Builder $q) => $q->where(function (Builder $q) {
                    $like = '%'.trim($this->search).'%';

                    $q->whereHas('product', fn (Builder $q) => $q->whereAny(['name', 'sku'], 'like', $like))
                        ->orWhereHas('variant', fn (Builder $q) => $q->whereAny(['variant_name', 'sku'], 'like', $like));
                }))
                ->when($this->stock === 'low', fn (Builder $q) => $q->lowStock())
                ->when(in_array($this->stock, ['in_stock', 'out_of_stock'], true), fn (Builder $q) => $q->where('stock_status', $this->stock))
                ->with(['product.primaryImage', 'variant'])
                ->orderByDesc('product_id')
                ->orderBy('product_variant_id')
                ->paginate(20),
        ]);
    }
}
