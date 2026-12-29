<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(): View
    {
        return view('core.audit-logs.index');
    }
}
