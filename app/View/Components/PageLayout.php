<?php

namespace App\View\Components;

use Illuminate\View\Component;

class PageLayout extends Component
{
    /**
     * Create a new component instance.
     */
    public function __construct()
    {
        //
    }

    public function render()
    {
        // Resolves to resources/views/layouts/page.blade.php
        return view('layouts.page');
    }
}
