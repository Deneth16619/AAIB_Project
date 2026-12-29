<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(): View
    {
        return view('ticketing.tickets.index');
    }
}
