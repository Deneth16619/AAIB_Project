<?php

namespace Database\Seeders;

use App\Models\Ticketing\TicketCategory;
use Illuminate\Database\Seeder;

/** Adds missing categories only, so changes made on the categories page are kept. */
class TicketCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['IT Support', 'Accounts, e-mail and general help with computers', 'headset'],
            ['Hardware Issues', 'Desktops, laptops, monitors, UPS units and accessories', 'monitor'],
            ['Software Issues', 'Installation, errors, updates and licences', 'app-window'],
            ['Network Problems', 'Internet, Wi-Fi, LAN points and VPN', 'network'],
            ['Printer Problems', 'Printing, scanning, toner and paper jams', 'printer'],
            ['Electrical Issues', 'Lighting, sockets, wiring and generators', 'zap'],
            ['Office Maintenance', 'Furniture, plumbing, air conditioning and the building', 'wrench'],
            ['General Requests', 'Anything that does not fit another category', 'message-square'],
        ];

        foreach ($categories as $i => [$name, $description, $icon]) {
            TicketCategory::firstOrCreate(['name' => $name], ['description' => $description, 'icon' => $icon, 'sort_order' => ($i + 1) * 10]);
        }
    }
}
