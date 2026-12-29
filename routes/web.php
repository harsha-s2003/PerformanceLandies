<?php

use App\Http\Controllers\ProductFileController;
use App\Http\Controllers\ProfileController;
use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\AdminProfile;
use App\Livewire\Admin\Categories\CategoryForm;
use App\Livewire\Admin\Categories\CategoryIndex;
use App\Livewire\Admin\Inventory\InventoryIndex;
use App\Livewire\Admin\Products\ProductExport;
use App\Livewire\Admin\Products\ProductForm;
use App\Livewire\Admin\Products\ProductImportIndex;
use App\Livewire\Admin\Products\ProductImportShow;
use App\Livewire\Admin\Products\ProductIndex;
use App\Livewire\Admin\Products\ProductShow;
use App\Livewire\Admin\Subcategories\SubcategoryForm;
use App\Livewire\Admin\Subcategories\SubcategoryIndex;
use App\Livewire\Admin\Terms\BrandIndex;
use App\Livewire\Admin\Terms\TagIndex;
use App\Livewire\User\UserDashboard;
use App\Livewire\User\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Home: guests land on the login page, logged-in users on their own
| role's dashboard. (The original welcome view is kept but no longer used.)
*/
Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect($request->user()->dashboardUrl())
        : redirect()->route('login');
})->name('home');

/*
| Breeze's generic `dashboard` route is kept (Breeze controllers and views
| link to it) but now forwards each user to their own role's dashboard.
*/
Route::get('/dashboard', function (Request $request) {
    return redirect($request->user()->dashboardUrl());
})->middleware(['auth', 'verified'])->name('dashboard');

/*
| Breeze account settings (profile, password, account deletion).
*/
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

/*
| Admin area: authenticated admins only (customers get 403).
*/
Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/dashboard', AdminDashboard::class)->middleware('verified')->name('dashboard');
        Route::livewire('/profile', AdminProfile::class)->name('profile');

        Route::livewire('/categories', CategoryIndex::class)->name('categories.index');
        Route::livewire('/categories/create', CategoryForm::class)->name('categories.create');
        Route::livewire('/categories/{category}/edit', CategoryForm::class)->name('categories.edit');

        Route::livewire('/subcategories', SubcategoryIndex::class)->name('subcategories.index');
        Route::livewire('/subcategories/create', SubcategoryForm::class)->name('subcategories.create');
        Route::livewire('/subcategories/{subcategory}/edit', SubcategoryForm::class)->name('subcategories.edit');

        Route::livewire('/products', ProductIndex::class)->name('products.index');
        Route::livewire('/products/create', ProductForm::class)->name('products.create');

        // Before /products/{product}, which would match them as well.
        Route::livewire('/products/import', ProductImportIndex::class)->name('products.import');
        Route::get('/products/import/template', [ProductFileController::class, 'template'])->name('products.import.template');
        Route::livewire('/products/import/{import}', ProductImportShow::class)->whereNumber('import')->name('products.import.show');
        Route::get('/products/import/{import}/report', [ProductFileController::class, 'report'])->whereNumber('import')->name('products.import.report');
        Route::livewire('/products/export', ProductExport::class)->name('products.export');
        Route::get('/products/export/download', [ProductFileController::class, 'export'])->name('products.export.download');

        Route::livewire('/products/{product}', ProductShow::class)->name('products.show');
        Route::livewire('/products/{product}/edit', ProductForm::class)->name('products.edit');

        Route::livewire('/brands', BrandIndex::class)->name('brands.index');
        Route::livewire('/tags', TagIndex::class)->name('tags.index');
        Route::livewire('/inventory', InventoryIndex::class)->name('inventory.index');
    });

/*
| Customer area: authenticated customers only (admins get 403).
*/
Route::middleware(['auth', 'customer'])
    ->prefix('user')
    ->name('user.')
    ->group(function () {
        Route::livewire('/dashboard', UserDashboard::class)->middleware('verified')->name('dashboard');
        Route::livewire('/profile', UserProfile::class)->name('profile');
    });

require __DIR__.'/auth.php';
