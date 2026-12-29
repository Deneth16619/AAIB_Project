<?php

namespace App\Support;

use App\Models\User;

class Menu
{
    /** One file per member in config/menu, shown in this order. */
    private const MODULES = ['core', 'inventory', 'ticketing'];

    /** Menu sections with only the items this user may open. Empty sections are dropped. */
    public static function for(User $user): array
    {
        return collect(self::MODULES)
            ->map(fn (string $module) => config("menu.$module"))
            ->map(fn (array $section) => [
                'title' => $section['title'],
                'items' => array_values(array_filter(
                    $section['items'],
                    fn (array $item) => $user->can($item['permission'])
                )),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();
    }
}
