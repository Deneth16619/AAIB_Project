<?php

namespace Database\Seeders\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransactionType;
use App\Models\Inventory\StockTransfer;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;

/** One transfer on its way to Kandy, and one that is not sent yet. */
class StockTransferSampleSeeder extends Seeder
{
    public function run(): void
    {
        if (StockTransfer::exists()) {
            return;
        }

        $user = User::where('email', 'storekeeper@aaib.test')->sole();
        $kandy = Office::where('code', 'KDY')->sole();
        $mouse = InventoryItem::where('code', 'MOU-USB')->sole();
        $pen = InventoryItem::where('code', 'PEN-BLU')->sole();

        // Receive the mice first, so there is always enough to send.
        OfficeStock::move($user->office, $mouse, StockTransactionType::Receive, 4, $user, 'Sample delivery');
        $this->transfer($user, $kandy, 'For the new branch desks', [$mouse->id => 4])->send($user);
        $this->transfer($user, $kandy, 'Monthly supplies', [$pen->id => 5, $mouse->id => 1]);
    }

    private function transfer(User $user, Office $to, string $note, array $quantities): StockTransfer
    {
        $transfer = StockTransfer::create([
            'from_office_id' => $user->office_id, 'to_office_id' => $to->id, 'note' => $note, 'created_by' => $user->id,
        ]);

        foreach ($quantities as $itemId => $quantity) {
            $transfer->lines()->create(['inventory_item_id' => $itemId, 'quantity' => $quantity]);
        }

        return $transfer;
    }
}
