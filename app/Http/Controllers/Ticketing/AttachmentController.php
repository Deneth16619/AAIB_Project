<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class AttachmentController extends Controller
{
    public function index(): View
    {
        return view('ticketing.attachments.index');
    }
}
