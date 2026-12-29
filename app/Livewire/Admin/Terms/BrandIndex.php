<?php

namespace App\Livewire\Admin\Terms;

use App\Models\Brand;

class BrandIndex extends TermIndex
{
    protected function model(): string
    {
        return Brand::class;
    }

    protected function labels(): array
    {
        return ['singular' => __('Brand'), 'plural' => __('Brands')];
    }
}
