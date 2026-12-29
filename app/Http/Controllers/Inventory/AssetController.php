<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function index(): View
    {
        return view('inventory.assets.index');
    }
}
