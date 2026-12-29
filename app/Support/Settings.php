<?php

namespace App\Support;

use App\Models\SystemSetting;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;

/**
 * The settings an administrator can change, for every module:
 * Settings::get('organization_name') and Settings::date($order->created_at).
 * Only the keys listed here are ever shown. Never add passwords or .env values.
 */
class Settings
{
    public const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd M Y'];

    private const DEFAULTS = [
        'organization_name' => 'AAIB',
        'contact_email' => null,
        'contact_phone' => null,
        'contact_address' => null,
        'date_format' => 'Y-m-d',
        'registration_open' => '1',
    ];

    public static function rules(): array
    {
        return [
            'organization_name' => ['required', 'string', 'max:40'],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
            'contact_address' => ['nullable', 'string', 'max:500'],
            'date_format' => ['required', Rule::in(self::DATE_FORMATS)],
            'registration_open' => ['required', Rule::in(['0', '1'])],
        ];
    }

    /** Read from the database once per request. */
    public static function all(): array
    {
        if (! app()->bound(self::class)) {
            $saved = SystemSetting::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();
            app()->instance(self::class, $saved + self::DEFAULTS);
        }

        return app(self::class);
    }

    public static function get(string $key): ?string
    {
        return self::all()[$key];
    }

    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        app()->forgetInstance(self::class);
    }

    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->format(self::get('date_format'));
    }

    public static function dateTime(?CarbonInterface $date): ?string
    {
        return $date?->format(self::get('date_format').' H:i');
    }
}
