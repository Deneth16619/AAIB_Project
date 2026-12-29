<?php

namespace App\Http\Controllers;

use App\Support\CoreDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CoreDashboard $core): View
    {
        $user = $request->user()->loadMissing(['roles.permissions', 'office', 'department']);

        return view('dashboard', [
            'user' => $user,
            'core' => $core->for($user),
            'recentLogins' => $user->loginHistory()->latest('id')->limit(5)->get(),
        ]);
    }
}
