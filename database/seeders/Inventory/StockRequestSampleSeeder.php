<?php

namespace Database\Seeders\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\StockRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Two requests from the head office employee: one waiting, one approved. */
class StockRequestSampleSeeder extends Seeder
{
    public function run(): void
    {
        if (StockRequest::exists()) {
            return;
        }

        $employee = User::where('email', 'employee@aaib.test')->sole();
        $manager = User::where('email', 'manager@aaib.test')->sole();

        $this->request($employee, 'New staff desk', ['MOU-USB' => 1, 'PEN-BLU' => 1]);
        $this->request($employee, 'Training session', ['PEN-BLU' => 2])->decide(true, $manager, 'Fine for this month');
    }

    private function request(User $user, string $purpose, array $quantities): StockRequest
    {
        $request = StockRequest::create(['office_id' => $user->office_id, 'requested_by' => $user->id, 'purpose' => $purpose]);

        foreach ($quantities as $code => $quantity) {
            $request->lines()->create([
                'inventory_item_id' => InventoryItem::where('code', $code)->sole()->id,
                'quantity' => $quantity,
            ]);
        }

        return $request;
    }
}
