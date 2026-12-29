<?php

namespace App\Http\Controllers\Core;

use App\Enums\LoginStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\FiltersByDate;
use App\Models\LoginHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Read only. */
class LoginHistoryController extends Controller
{
    use FiltersByDate;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'result' => ['nullable', Rule::enum(LoginStatus::class)],
        ] + $this->dateRules()) + ['q' => null, 'result' => null, 'from' => null, 'to' => null];

        $logins = LoginHistory::with('user')
            ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('email', "%$search%")
                ->orWhereHas('user', fn ($user) => $user->whereLike('name', "%$search%"))))
            ->when($filters['result'], fn ($query, $result) => $query->where('status', $result));

        return view('core.login-history.index', [
            'logins' => $this->betweenDates($logins, 'attempted_at', $filters)->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'results' => collect(LoginStatus::cases())->pluck('name', 'value'),
        ]);
    }
}
