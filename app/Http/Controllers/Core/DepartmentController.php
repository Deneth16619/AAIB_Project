<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('core.departments.index');
    }
}
