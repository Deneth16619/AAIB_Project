<?php

namespace Tests\Feature\Ticketing;

use App\Enums\OfficeType;
use App\Models\Department;
use App\Models\Office;
use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class TicketingTestCase extends TestCase
{
    use RefreshDatabase;

    private static bool $standInsReady = false;

    protected Office $office;

    protected Office $otherOffice;

    protected Department $it;

    protected User $employee;

    protected User $officer;

    protected User $manager;

    protected function beforeRefreshingDatabase(): void
    {
        $this->app->make('migrator')->path(__DIR__.'/Fixtures');
        if (! self::$standInsReady) {
            // Other test classes may have migrated without the stand-ins.
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
            self::$standInsReady = true;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->office = Office::where('code', 'HO')->sole();
        $this->otherOffice = Office::create(['name' => 'Kandy', 'code' => 'KDY', 'type' => OfficeType::Regional]);
        $this->it = Department::create(['office_id' => $this->office->id, 'name' => 'IT', 'code' => 'IT']);
        $this->employee = $this->person('employee');
        $this->officer = $this->person('technician', department: $this->it);
        $this->manager = $this->person('office-manager');
    }

    protected function person(string $role, ?Office $office = null, ?Department $department = null): User
    {
        $user = $this->userWithRole($role);
        $user->update(['office_id' => ($office ?? $this->office)->id, 'department_id' => $department?->id]);

        return $user;
    }

    protected function admin(): User
    {
        return User::where('email', config('aaib.admin.email'))->sole();
    }

    protected function form(array $changes = []): array
    {
        return $changes + [
            'subject' => 'Printer jams', 'description' => 'Every page jams.', 'priority' => 'medium',
            'category_id' => TicketCategory::where('name', 'Printer Problems')->value('id'),
        ];
    }

    protected function ticket(?User $by = null, array $changes = []): Ticket
    {
        $this->actingAs($by ?? $this->employee)->post('/ticketing/tickets', $this->form($changes))->assertSessionHasNoErrors();

        return Ticket::latest('id')->first();
    }

    protected function assignedTicket(array $changes = []): Ticket
    {
        $ticket = $this->ticket(changes: $changes);
        $this->step($this->manager, $ticket, 'assign', ['officer_id' => $this->officer->id])->assertSessionHasNoErrors();

        return $ticket->refresh();
    }

    protected function step(User $user, Ticket $ticket, string $action, array $data = [])
    {
        return $this->actingAs($user)->post("/ticketing/tickets/{$ticket->id}/$action", $data);
    }

    protected function move(User $user, Ticket $ticket, string $status, ?string $note = null)
    {
        return $this->step($user, $ticket, 'status', ['status' => $status, 'note' => $note]);
    }

    protected function asset(?Office $office = null): int
    {
        return DB::table('assets')->insertGetId(['asset_tag' => 'PRN-001', 'name' => 'Laser printer', 'condition' => 'Fair', 'office_id' => ($office ?? $this->office)->id]);
    }

    protected function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }
}
