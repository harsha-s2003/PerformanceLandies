<?php

namespace App\Http\Controllers;

use App\Exports\ImportReport;
use App\Exports\ProductWorkbook;
use App\Models\Product;
use App\Models\ProductImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Downloads of the product import and export. Ordinary links, because
 * Livewire would have to hold a whole file in memory to send it.
 */
class ProductFileController extends Controller
{
    public function __construct()
    {
        Gate::authorize('manage-catalog');
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new ProductWorkbook, 'product-import-template.xlsx');
    }

    public function export(Request $request): BinaryFileResponse
    {
        set_time_limit(300);

        $filters = $request->validate([
            'ids' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/', 'max:5000'],
            ...array_fill_keys(Product::FILTERS, ['nullable', 'string', 'max:255']),
        ]);

        $products = Product::query()
            ->filter($filters)
            ->when($filters['ids'] ?? null, fn ($query, string $ids) => $query->whereKey(array_map(intval(...), explode(',', $ids))));

        return Excel::download(new ProductWorkbook($products), 'products-'.now()->format('Y-m-d-His').'.xlsx');
    }

    public function report(ProductImport $import): BinaryFileResponse
    {
        $name = Str::slug(pathinfo($import->file_name, PATHINFO_FILENAME)) ?: 'import';

        return Excel::download(new ImportReport($import), "{$name}-errors.xlsx");
    }
}
