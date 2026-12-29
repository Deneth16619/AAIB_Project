<?php

namespace Database\Seeders\Inventory;

use App\Models\Inventory\Asset;
use App\Models\Inventory\ItemCategory;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Five assets: assigned, in maintenance, moved between offices, and two available. */
class AssetSampleSeeder extends Seeder
{
    public function run(): void
    {
        if (Asset::exists()) {
            return;
        }

        $keeper = User::where('email', 'storekeeper@aaib.test')->sole();
        $employee = User::where('email', 'employee@aaib.test')->sole();
        $technician = User::where('email', 'technician@aaib.test')->sole();
        $head = $keeper->office;
        $kandy = Office::where('code', 'KDY')->sole();

        $equipment = ItemCategory::firstOrCreate(['parent_id' => null, 'name' => 'Equipment']);
        $computers = ItemCategory::firstOrCreate(['parent_id' => $equipment->id, 'name' => 'Computers']);
        $machines = ItemCategory::firstOrCreate(['parent_id' => $equipment->id, 'name' => 'Office machines']);

        $this->asset($head, $computers, 'LAP-001', 'Dell Latitude laptop', 'DL-7781', 285000)
            ->assignTo($employee, $keeper, 'With charger and bag');
        $this->asset($head, $computers, 'LAP-002', 'HP ProBook laptop', 'HP-4410', 240000);
        $this->asset($head, $machines, 'PRJ-001', 'Epson projector', 'EP-0092', 165000)
            ->startMaintenance(['problem' => 'Lamp is dim', 'vendor' => null, 'started_on' => now()->format('Y-m-d')], $technician);
        $this->asset($head, $machines, 'PRN-001', 'Canon laser printer', 'CN-3307', 92000)
            ->transferTo($kandy, $keeper, 'For the front desk');
        $this->asset($kandy, $computers, 'LAP-003', 'Lenovo ThinkPad laptop', 'LN-5521', 310000);
    }

    private function asset(Office $office, ItemCategory $category, string $code, string $name, string $serial, int $cost): Asset
    {
        $asset = new Asset([
            'code' => $code, 'name' => $name, 'item_category_id' => $category->id, 'serial_no' => $serial,
            'purchase_date' => '2026-03-10', 'purchase_cost' => $cost, 'warranty_until' => '2029-03-10',
        ]);
        $asset->office_id = $office->id;
        $asset->save();

        return $asset;
    }
}
