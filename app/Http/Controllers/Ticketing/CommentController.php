<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class CommentController extends Controller
{
    public function index(): View
    {
        return view('ticketing.comments.index');
    }
}
