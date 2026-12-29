<?php

namespace Database\Seeders\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\ItemCategory;
use Illuminate\Database\Seeder;

/**
 * Sample data for development. Safe to run again:
 * php artisan db:seed --class="Database\Seeders\Inventory\InventorySampleSeeder"
 */
class InventorySampleSeeder extends Seeder
{
    /** Main category => subcategory => items: code, name, unit, reorder level. */
    private const ITEMS = [
        'Stationery' => [
            'Paper' => [['PAP-A4', 'A4 paper 80gsm', 'ream', 20], ['PAP-A3', 'A3 paper 80gsm', 'ream', 5]],
            'Writing' => [['PEN-BLU', 'Blue ballpoint pen', 'box', 10], ['MRK-WB', 'Whiteboard marker', 'pcs', 12]],
        ],
        'IT supplies' => [
            'Printer supplies' => [['TON-BLK', 'Black toner cartridge', 'pcs', 4]],
            'Cables and accessories' => [['CAB-HDMI', 'HDMI cable 2m', 'pcs', 5], ['MOU-USB', 'USB mouse', 'pcs', 5]],
        ],
        'Cleaning' => [
            'Washroom' => [['SOAP-HND', 'Hand soap 500ml', 'bottle', 10], ['TIS-ROLL', 'Tissue roll', 'pack', 15]],
        ],
    ];

    public function run(): void
    {
        foreach (self::ITEMS as $mainName => $subcategories) {
            $main = ItemCategory::firstOrCreate(['parent_id' => null, 'name' => $mainName]);

            foreach ($subcategories as $name => $items) {
                $category = ItemCategory::firstOrCreate(['parent_id' => $main->id, 'name' => $name]);

                foreach ($items as [$code, $itemName, $unit, $reorderLevel]) {
                    InventoryItem::firstOrCreate(['code' => $code], [
                        'item_category_id' => $category->id,
                        'name' => $itemName,
                        'unit' => $unit,
                        'reorder_level' => $reorderLevel,
                    ]);
                }
            }
        }
    }
}
