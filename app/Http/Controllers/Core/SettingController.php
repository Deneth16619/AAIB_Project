<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        return view('core.settings.index', [
            'settings' => Settings::all(),
            'dateFormats' => collect(Settings::DATE_FORMATS)->mapWithKeys(fn ($format) => [$format => now()->format($format)]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(Settings::rules(), [
            'contact_phone.regex' => 'Use only numbers, spaces and + ( ) - in the phone number.',
        ]);
        $old = Settings::all();
        $new = array_diff_assoc($data, $old);

        if ($new !== []) {
            DB::transaction(function () use ($old, $new) {
                Settings::save($new);
                AuditLog::record('settings.updated', null, array_intersect_key($old, $new), $new);
            });
        }

        return to_route('core.settings.index')->with('status', 'Settings saved.');
    }
}
