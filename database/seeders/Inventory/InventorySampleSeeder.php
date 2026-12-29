<?php

namespace Database\Seeders\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\ItemCategory;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransactionType;
use App\Models\Office;
use App\Models\User;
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

    /** Office code => item code => quantity. */
    private const STOCK = [
        'HO' => ['PAP-A4' => 120, 'PAP-A3' => 4, 'PEN-BLU' => 35, 'TON-BLK' => 3, 'MOU-USB' => 14],
        'KDY' => ['PAP-A4' => 18, 'PEN-BLU' => 12, 'SOAP-HND' => 6],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample data is not for production.');

            return;
        }

        $this->call(StaffSampleSeeder::class);
        $this->seedItems();

        // Only fill an empty stock table, so running this again never adds stock twice.
        if (OfficeStock::doesntExist()) {
            $this->seedStock();
        }

        $this->call([StockRequestSampleSeeder::class, StockTransferSampleSeeder::class, AssetSampleSeeder::class]);
    }

    private function seedStock(): void
    {
        $user = User::where('email', 'storekeeper@aaib.test')->sole();

        foreach (self::STOCK as $officeCode => $quantities) {
            $office = Office::where('code', $officeCode)->sole();

            foreach ($quantities as $itemCode => $quantity) {
                $item = InventoryItem::where('code', $itemCode)->sole();
                OfficeStock::move($office, $item, StockTransactionType::Receive, $quantity, $user, 'Opening stock');
            }
        }
    }

    private function seedItems(): void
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
