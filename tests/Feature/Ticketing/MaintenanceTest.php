<?php

namespace Tests\Feature\Ticketing;

use App\Contracts\Ticketing\StockService;
use App\Enums\ApprovalStatus;
use App\Enums\Ticketing\MaintenanceStatus;
use App\Enums\Ticketing\PartStatus;
use App\Models\ApprovalRequest;
use App\Models\Ticketing\MaintenancePart;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ticketing\Fixtures\FakeStock;

class MaintenanceTest extends TicketingTestCase
{
    private function work(User $user, MaintenanceRecord $record, string $action, array $data = [])
    {
        return $this->actingAs($user)->post("/ticketing/maintenance/{$record->id}/$action", $data);
    }

    private function part(User $user, MaintenancePart $part, string $action, array $data = [])
    {
        return $this->actingAs($user)->post("/ticketing/parts/{$part->id}/$action", $data);
    }

    private function started(?int $asset = null): MaintenanceRecord
    {
        $ticket = $this->assignedTicket($asset ? ['asset_id' => $asset] : []);
        $this->actingAs($this->officer)->post('/ticketing/maintenance', ['title' => 'Replace roller', 'ticket_id' => $ticket->id, 'technician_id' => $this->officer->id])->assertSessionHasNoErrors();
        $record = MaintenanceRecord::latest('id')->first();
        $this->work($this->officer, $record, 'start')->assertSessionHasNoErrors();

        return $record->refresh();
    }

    private function requestPart(MaintenanceRecord $record, int $quantity = 2): MaintenancePart
    {
        $item = DB::table('inventory_items')->insertGetId(['item_code' => 'ROL-1', 'name' => 'Pickup roller', 'unit_cost' => 1250.50, 'quantity' => 5]);
        $this->work($this->officer, $record, 'parts', ['item_id' => $item, 'quantity' => $quantity])->assertSessionHasNoErrors();

        return MaintenancePart::latest('id')->first();
    }

    public function test_work_on_a_tickets_asset_is_recorded_from_start_to_finish(): void
    {
        $asset = $this->asset();
        $record = $this->started($asset);
        $this->assertMatchesRegularExpression('/^MNT-\d{4}-\d{6}$/', $record->record_no);
        $this->assertSame($asset, $record->asset_id);
        $this->assertSame('Fair', $record->condition_before);

        $this->move($this->officer, $record->ticket, 'in_progress')->assertSessionHasNoErrors();
        $this->move($this->officer, $record->ticket, 'resolved', 'Done')->assertSessionHasErrors('status');

        $this->work($this->officer, $record, 'complete', ['outcome' => 'Works', 'condition_after' => 'Good'])->assertSessionHasErrors('record');
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'inspection', 'body' => 'Roller worn'])->assertSessionHasNoErrors();
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'cost', 'body' => 'Two hours', 'cost_type' => 'labour', 'amount' => '1500.25'])->assertSessionHasNoErrors();
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'cost', 'body' => 'One hour', 'cost_type' => 'labour', 'amount' => '750'])->assertSessionHasNoErrors();
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'cost', 'body' => 'Bad', 'cost_type' => 'labour', 'amount' => '-5'])->assertSessionHasErrors('amount');
        $this->work($this->officer, $record, 'complete', ['outcome' => 'Works'])->assertSessionHasErrors('condition_after');
        $this->work($this->officer, $record, 'complete', ['outcome' => 'Works', 'condition_after' => 'Good'])->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame(MaintenanceStatus::Completed, $record->status);
        $this->assertEquals(2250.25, $record->labour_cost);
        $this->assertSame('Good', DB::table('assets')->find($asset)->condition);
        $this->move($this->officer, $record->ticket, 'resolved', 'Done')->assertSessionHasNoErrors();

        // Finished records are final.
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'repair', 'body' => 'Later'])->assertSessionHasErrors('record');
        $this->work($this->manager, $record, 'cancel', ['reason' => 'No'])->assertSessionHasErrors('record');

        $this->get("/ticketing/maintenance/{$record->id}")->assertOk()->assertSee('Roller worn');
        $this->get("/ticketing/assets/$asset")->assertOk()->assertSee($record->record_no);
    }

    public function test_part_is_approved_by_someone_else_then_issued_and_returned_through_the_stock_service(): void
    {
        $this->app->bind(StockService::class, FakeStock::class);
        $record = $this->started();
        $part = $this->requestPart($record);
        $stock = fn () => (int) DB::table('inventory_items')->value('quantity');

        $approval = ApprovalRequest::sole();
        $this->assertSame($part->id, $approval->approvable_id);
        $this->assertSame('office-manager', $approval->steps->sole()->role->slug);

        $this->part($this->officer, $part, 'approve')->assertForbidden();
        $this->part($this->officer, $part, 'issue')->assertSessionHasErrors('part');
        $this->part($this->manager, $part, 'approve')->assertSessionHasNoErrors();
        $this->assertSame(ApprovalStatus::Approved, $approval->refresh()->status);
        $this->assertSame($this->manager->id, $approval->steps->sole()->decided_by);
        $this->assertSame(5, $stock());

        $this->part($this->officer, $part, 'issue')->assertSessionHasNoErrors();
        $this->part($this->officer, $part, 'issue')->assertSessionHasErrors('part');
        $this->assertSame(3, $stock());
        $this->assertEquals(2501, $record->refresh()->parts_cost);
        $this->assertNotNull($part->refresh()->stock_reference);

        $this->part($this->officer, $part, 'return')->assertSessionHasNoErrors();
        $this->assertSame(5, $stock());
        $this->assertEquals(0, $record->refresh()->parts_cost);
        $this->assertSame(PartStatus::Returned, $part->refresh()->status);
    }

    public function test_refused_stock_movement_changes_nothing(): void
    {
        $this->app->bind(StockService::class, FakeStock::class);
        $part = $this->requestPart($this->started(), 9);
        $this->part($this->manager, $part, 'approve')->assertSessionHasNoErrors();
        $this->part($this->officer, $part, 'issue')->assertSessionHasErrors('part');

        $this->assertSame(PartStatus::Approved, $part->refresh()->status);
        $this->assertSame(5, (int) DB::table('inventory_items')->value('quantity'));
    }

    public function test_parts_cannot_be_issued_or_change_stock_without_member_02s_service(): void
    {
        $part = $this->requestPart($record = $this->started());
        $this->part($this->manager, $part, 'approve')->assertSessionHasNoErrors();
        $this->part($this->officer, $part, 'issue')->assertSessionHasErrors('part');
        $this->assertSame(5, (int) DB::table('inventory_items')->value('quantity'));

        // The open part blocks completion until it is cancelled.
        $this->work($this->officer, $record, 'entries', ['entry_type' => 'repair', 'body' => 'Cleaned']);
        $this->work($this->officer, $record, 'complete', ['outcome' => 'Works'])->assertSessionHasErrors('record');
        $this->part($this->officer, $part, 'cancel')->assertSessionHasNoErrors();
        $this->work($this->officer, $record, 'complete', ['outcome' => 'Works'])->assertSessionHasNoErrors();
    }

    public function test_decision_on_the_shared_approval_request_reaches_the_part(): void
    {
        $part = $this->requestPart($this->started());
        $approval = ApprovalRequest::sole();
        $approval->steps()->update(['status' => 'rejected', 'decided_by' => $this->manager->id, 'decided_at' => now(), 'comment' => 'Too expensive']);
        $approval->update(['status' => ApprovalStatus::Rejected]);

        $part->refresh();
        $this->assertSame(PartStatus::Rejected, $part->status);
        $this->assertSame('Too expensive', $part->decision_note);
        $this->assertSame($this->manager->id, $part->decided_by);
    }

    public function test_requester_cannot_approve_an_own_part(): void
    {
        $admin = $this->admin();
        $record = $this->started();
        $item = DB::table('inventory_items')->insertGetId(['item_code' => 'X', 'name' => 'Fuse', 'unit_cost' => 1, 'quantity' => 1]);
        $this->work($admin, $record, 'parts', ['item_id' => $item, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->part($admin, MaintenancePart::sole(), 'approve')->assertSessionHasErrors('part');
    }

    public function test_access_to_maintenance_is_limited(): void
    {
        $record = $this->started();
        $otherOfficer = $this->person('technician');
        $otherManager = $this->person('office-manager', $this->otherOffice);

        foreach ([$otherOfficer, $otherManager, $this->employee] as $user) {
            $this->actingAs($user)->get("/ticketing/maintenance/{$record->id}")->assertForbidden();
            $this->work($user, $record, 'complete', ['outcome' => 'x'])->assertForbidden();
            $this->work($user, $record, 'assign', ['technician_id' => $otherOfficer->id])->assertForbidden();
        }
        $this->actingAs($otherOfficer)->get('/ticketing/maintenance')->assertOk()->assertDontSee($record->record_no);
        $this->post('/ticketing/maintenance', ['title' => 'x', 'ticket_id' => $record->ticket_id])->assertForbidden();

        $this->work($this->officer, $record, 'assign', ['technician_id' => $otherOfficer->id])->assertForbidden();
        $this->work($this->manager, $record, 'assign', ['technician_id' => $this->employee->id])->assertSessionHasErrors('technician_id');
        $this->work($this->manager, $record, 'assign', ['technician_id' => $otherOfficer->id])->assertSessionHasNoErrors();
        $this->actingAs($otherOfficer)->get("/ticketing/maintenance/{$record->id}")->assertOk();
    }
}
