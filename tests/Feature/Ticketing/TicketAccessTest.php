<?php

namespace Tests\Feature\Ticketing;

use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketAttachment;
use App\Models\Ticketing\TicketComment;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TicketAccessTest extends TicketingTestCase
{
    /** A real 1 x 1 image, so the tests do not need the GD extension. */
    private function png(string $name): File
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    }

    public function test_each_role_sees_only_its_own_scope_in_lists_and_pages(): void
    {
        $mine = $this->assignedTicket();
        $colleague = $this->ticket($this->person('employee'));
        $remote = $this->ticket($this->person('employee', $this->otherOffice));

        $expected = [
            'employee' => [$this->employee, [$mine]],
            'officer' => [$this->officer, [$mine]],
            'manager' => [$this->manager, [$mine, $colleague]],
            'admin' => [$this->admin(), [$mine, $colleague, $remote]],
        ];
        foreach ($expected as $who => [$user, $visible]) {
            $this->flushSession(); // drops the message naming the ticket created last
            $list = $this->actingAs($user)->get('/ticketing/tickets')->assertOk();
            foreach ([$mine, $colleague, $remote] as $ticket) {
                $page = $this->get("/ticketing/tickets/{$ticket->id}");
                if (in_array($ticket, $visible, true)) {
                    $list->assertSee($ticket->ticket_no);
                    $page->assertOk();
                } else {
                    $list->assertDontSee($ticket->ticket_no);
                    $this->assertSame(403, $page->status(), "$who must not open {$ticket->ticket_no}");
                }
            }
        }
    }

    public function test_actions_on_a_hidden_ticket_are_forbidden(): void
    {
        $ticket = $this->assignedTicket();
        $stranger = $this->person('employee');
        foreach (['assign', 'claim', 'status', 'triage', 'feedback', 'comments'] as $action) {
            $this->step($stranger, $ticket, $action, ['body' => 'Hi', 'status' => 'closed'])->assertForbidden();
        }
        // A manager of another office has the permission but not the scope.
        $this->step($this->person('office-manager', $this->otherOffice), $ticket, 'assign', ['officer_id' => $this->officer->id])->assertForbidden();
    }

    public function test_internal_notes_and_their_files_stay_hidden_from_the_requester(): void
    {
        Storage::fake('local');
        $ticket = $this->assignedTicket();
        $this->step($this->officer, $ticket, 'comments', ['body' => 'Secret remark', 'is_internal' => 1, 'attachments' => [UploadedFile::fake()->createWithContent('secret.txt', 'secret text')]])->assertSessionHasNoErrors();
        $this->step($this->officer, $ticket, 'comments', ['body' => 'Public answer'])->assertSessionHasNoErrors();
        $file = TicketAttachment::sole();

        $this->actingAs($this->employee);
        $this->get("/ticketing/tickets/{$ticket->id}")->assertOk()->assertSee('Public answer')->assertDontSee('Secret remark')->assertDontSee('secret.txt');
        $this->get('/ticketing/comments')->assertSee('Public answer')->assertDontSee('Secret remark');
        $this->get('/ticketing/attachments')->assertDontSee('secret.txt');
        $this->get("/ticketing/attachments/{$file->id}")->assertForbidden();
        $this->assertNotContains("Internal note on {$ticket->ticket_no}", $this->titles($this->employee));

        $this->step($this->employee, $ticket, 'comments', ['body' => 'Mine', 'is_internal' => 1])->assertForbidden();
        $this->assertSame(2, TicketComment::count());

        foreach ([$this->officer, $this->manager] as $staff) {
            $this->actingAs($staff)->get("/ticketing/tickets/{$ticket->id}")->assertSee('Secret remark')->assertSee('secret.txt');
            $this->get("/ticketing/attachments/{$file->id}")->assertOk();
        }
    }

    public function test_file_is_stored_privately_and_downloaded_only_by_people_who_see_the_ticket(): void
    {
        Storage::fake('local');
        $ticket = $this->ticket(changes: ['attachments' => [$this->png('photo.png')]]);
        $file = $ticket->attachments()->sole();
        Storage::disk('local')->assertExists($file->stored_path);
        $this->assertStringNotContainsString('photo', $file->stored_path);

        $this->actingAs($this->employee)->get("/ticketing/attachments/{$file->id}")->assertOk()
            ->assertDownload('photo.png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->person('employee'))->get("/ticketing/attachments/{$file->id}")->assertForbidden();
    }

    public function test_dangerous_files_are_refused_and_nothing_is_saved(): void
    {
        Storage::fake('local');
        $bad = [
            'wrong type' => UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'),
            'disguised' => UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'),
            'html as text image' => UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
            'empty' => UploadedFile::fake()->createWithContent('empty.txt', ''),
            'macro' => UploadedFile::fake()->createWithContent('letter.docx', "PK\x03\x04".str_repeat("\0", 26).'word/document.xml word/vbaProject.bin'),
            'not a document' => UploadedFile::fake()->createWithContent('letter.docx', "PK\x03\x04".str_repeat("\0", 26).'other.txt'),
            'too large' => $this->png('big.png')->size(6000),
        ];
        $good = $this->png('good.png');
        foreach ($bad as $why => $file) {
            $response = $this->actingAs($this->employee)->post('/ticketing/tickets', $this->form(['attachments' => [$good, $file]]));
            $this->assertTrue($response->getSession()->has('errors'), "$why was accepted");
            $this->app['session']->forget('errors');
        }
        $this->post('/ticketing/tickets', $this->form(['attachments' => array_fill(0, 6, $good)]))->assertSessionHasErrors('attachments');

        $this->assertSame(0, Ticket::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_stored_files_are_removed_when_saving_fails(): void
    {
        Storage::fake('local');
        TicketAttachment::created(fn () => throw new \RuntimeException('Simulated failure'));

        $this->actingAs($this->employee)->post('/ticketing/tickets', $this->form(['attachments' => [$this->png('a.png')]]))->assertServerError();

        $this->assertSame(0, Ticket::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        TicketAttachment::flushEventListeners();
    }

    public function test_employee_can_only_pick_assets_of_the_own_office(): void
    {
        $own = $this->asset();
        $remote = $this->asset($this->otherOffice);

        $this->actingAs($this->employee)->getJson('/ticketing/lookup/assets?q=PRN')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $own);
        $this->post('/ticketing/tickets', $this->form(['asset_id' => $remote]))->assertSessionHasErrors('asset_id');
        $this->assertSame($own, $this->ticket(changes: ['asset_id' => $own])->asset_id);
        $this->actingAs($this->officer)->getJson('/ticketing/lookup/assets?q=PRN')->assertJsonCount(2);
    }

    public function test_module_works_while_the_inventory_tables_are_missing(): void
    {
        config(['ticketing.assets.table' => 'missing_assets', 'ticketing.items.table' => 'missing_items']);

        $this->actingAs($this->employee)->get('/ticketing/tickets/create')->assertOk()->assertSee('The asset register is not connected yet');
        $this->getJson('/ticketing/lookup/assets?q=PRN')->assertOk()->assertExactJson([]);
        $this->post('/ticketing/tickets', $this->form(['asset_id' => 1]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->officer)->getJson('/ticketing/lookup/items?q=roller')->assertOk()->assertExactJson([]);
    }

    public function test_notifications_belong_to_one_person(): void
    {
        $ticket = $this->ticket();
        $notification = $this->manager->notifications()->sole();

        $this->actingAs($this->employee)->get("/ticketing/notifications/{$notification->id}")->assertNotFound();
        $this->actingAs($this->manager)->get('/ticketing/notifications')->assertOk()->assertSee($ticket->ticket_no);
        $this->get("/ticketing/notifications/{$notification->id}")->assertRedirect("/ticketing/tickets/{$ticket->id}");
        $this->assertNotNull($notification->refresh()->read_at);
    }

    public function test_list_filters_and_user_text_is_escaped(): void
    {
        $this->ticket(changes: ['subject' => '<script>alert(1)</script>', 'priority' => 'low']);
        $this->ticket(changes: ['subject' => 'Broken 100% chair', 'priority' => 'high']);

        $this->get('/ticketing/my-tickets?priority=low')->assertSee('&lt;script&gt;alert(1)', false)->assertDontSee('<script>alert(1)', false)->assertDontSee('chair');
        $this->get('/ticketing/tickets?q=100%25')->assertSee('chair')->assertDontSee('alert(1)');
        $this->get('/ticketing/tickets?status=overdue')->assertSee('No tickets match this search.');
        DB::table('tickets')->update(['due_at' => now()->subDay()]);
        $this->get('/ticketing/tickets?status=overdue')->assertSee('chair');
    }

    public function test_only_administrators_manage_categories(): void
    {
        $this->actingAs($this->manager)->post('/ticketing/categories', ['name' => 'New', 'sort_order' => 1])->assertForbidden();
        $this->actingAs($this->admin())->post('/ticketing/categories', ['name' => 'Vehicles', 'sort_order' => 90, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/ticketing/categories', ['name' => 'Vehicles', 'sort_order' => 90])->assertSessionHasErrors('name');
        $this->actingAs($this->employee)->get('/ticketing/tickets/create')->assertSee('Vehicles');
    }
}
