<?php

namespace App\Livewire\Admin\Terms;

use App\Models\Tag;

class TagIndex extends TermIndex
{
    protected function model(): string
    {
        return Tag::class;
    }

    protected function labels(): array
    {
        return ['singular' => __('Tag'), 'plural' => __('Tags')];
    }
}
