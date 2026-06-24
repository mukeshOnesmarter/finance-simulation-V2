<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class FacultyLayout extends Component
{
    public function render(): View
    {
        return view('layouts.faculty');
    }
}
