<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(): View
    {
        return view('core.approvals.index');
    }
}
