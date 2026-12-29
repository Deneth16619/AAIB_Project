<?php

namespace Tests\Feature\Ticketing;

use App\Enums\Ticketing\TicketStatus;
use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketCategory;

class TicketWorkflowTest extends TicketingTestCase
{
    public function test_new_ticket_gets_a_unique_number_and_the_requesters_office(): void
    {
        $first = $this->ticket();
        $second = $this->ticket();

        $this->assertMatchesRegularExpression('/^TKT-\d{4}-\d{6}$/', $first->ticket_no);
        $this->assertNotSame($first->ticket_no, $second->ticket_no);
        $this->assertSame($this->employee->id, $first->requester_id);
        $this->assertSame($this->office->id, $first->office_id);
        $this->assertSame(TicketStatus::Submitted, $first->status);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $first->id, 'from_status' => null, 'to_status' => 'submitted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ticket.created', 'auditable_id' => $first->id, 'user_id' => $this->employee->id]);
    }

    public function test_invalid_input_is_refused(): void
    {
        $off = TicketCategory::create(['name' => 'Old', 'is_active' => false]);

        $this->actingAs($this->employee)
            ->post('/ticketing/tickets', ['subject' => '', 'description' => '', 'priority' => 'urgent', 'category_id' => $off->id])
            ->assertSessionHasErrors(['subject', 'description', 'priority', 'category_id']);
        $this->assertSame(0, Ticket::count());
    }

    public function test_ticket_goes_from_submitted_to_closed_with_full_history(): void
    {
        $ticket = $this->assignedTicket();
        $this->move($this->officer, $ticket, 'in_progress')->assertSessionHasNoErrors();
        $this->move($this->officer, $ticket, 'pending', 'Waiting for a part')->assertSessionHasNoErrors();
        $this->move($this->officer, $ticket, 'in_progress')->assertSessionHasNoErrors();
        $this->move($this->officer, $ticket, 'resolved')->assertSessionHasErrors('note');
        $this->move($this->officer, $ticket, 'resolved', 'Cleaned the rollers')->assertSessionHasNoErrors();
        $this->step($this->employee, $ticket, 'feedback', ['rating' => 5, 'comment' => 'Fast'])->assertSessionHasNoErrors();
        $this->step($this->employee, $ticket, 'feedback', ['rating' => 1])->assertSessionHasErrors('rating');
        $this->move($this->employee, $ticket, 'closed')->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Closed, $ticket->status);
        $this->assertSame('Cleaned the rollers', $ticket->resolution);
        $this->assertSame($this->officer->id, $ticket->resolved_by);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame(
            ['submitted', 'assigned', 'in_progress', 'pending', 'in_progress', 'resolved', 'closed'],
            $ticket->statusHistory()->orderBy('id')->get()->map(fn ($h) => $h->to_status->value)->all(),
        );
        $this->assertSame(5, $ticket->feedback->rating);
        $this->get("/ticketing/tickets/{$ticket->id}")->assertOk()->assertSee('Cleaned the rollers')
            ->assertSeeInOrder(['submitted the ticket', 'assigned the ticket to', 'from Submitted to Assigned']);
    }

    public function test_steps_outside_the_workflow_are_refused(): void
    {
        $ticket = $this->ticket();
        foreach (['in_progress', 'resolved', 'closed', 'assigned'] as $status) {
            $this->move($this->manager, $ticket, $status, 'Reason')->assertSessionHasErrors('status');
        }
        $this->move($this->employee, $ticket, 'rejected', 'Reason')->assertSessionHasErrors('status');
        $this->assertSame(TicketStatus::Submitted, $ticket->refresh()->status);

        $this->move($this->manager, $ticket, 'rejected')->assertSessionHasErrors('note');
        $this->move($this->manager, $ticket, 'rejected', 'Duplicate')->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Rejected, $ticket->refresh()->status);
    }

    public function test_reassignment_is_recorded_and_everyone_is_told(): void
    {
        $second = $this->person('technician', department: $this->it);
        $ticket = $this->assignedTicket();
        $this->step($this->manager, $ticket, 'assign', ['officer_id' => $this->officer->id])->assertSessionHasErrors('officer_id');
        $this->step($this->manager, $ticket, 'assign', ['officer_id' => $second->id, 'note' => 'On leave'])->assertSessionHasNoErrors();

        $this->assertSame($second->id, $ticket->refresh()->assigned_to);
        $this->assertDatabaseHas('ticket_assignments', ['ticket_id' => $ticket->id, 'from_user_id' => $this->officer->id, 'to_user_id' => $second->id, 'assigned_by' => $this->manager->id]);
        $this->assertContains("{$ticket->ticket_no} assigned to you", $this->titles($second));
        $this->assertContains("{$ticket->ticket_no} was given to someone else", $this->titles($this->officer));
        $this->assertContains("{$ticket->ticket_no} has been assigned", $this->titles($this->employee));
    }

    public function test_only_officers_can_be_assigned(): void
    {
        $ticket = $this->ticket();
        foreach ([$this->employee, $this->admin()] as $person) {
            $this->step($this->manager, $ticket, 'assign', ['officer_id' => $person->id])->assertSessionHasErrors('officer_id');
        }
        $this->step($this->manager, $ticket, 'assign')->assertSessionHasErrors('officer_id');
        $this->step($this->officer, $ticket, 'assign', ['officer_id' => $this->officer->id])->assertForbidden();
    }

    public function test_officer_takes_a_ticket_from_the_department_queue(): void
    {
        $ticket = $this->ticket();
        $this->step($this->manager, $ticket, 'assign', ['department_id' => $this->it->id])->assertSessionHasNoErrors();
        $this->assertContains("{$ticket->ticket_no} assigned to your department", $this->titles($this->officer));
        $this->actingAs($this->officer)->get('/ticketing/assigned')->assertSee($ticket->ticket_no);

        $this->move($this->manager, $ticket, 'in_progress')->assertSessionHasErrors('status');
        $this->step($this->officer, $ticket, 'claim')->assertSessionHasNoErrors();
        $this->assertSame($this->officer->id, $ticket->refresh()->assigned_to);
        $this->step($this->person('technician', department: $this->it), $ticket, 'claim')->assertSessionHasErrors('ticket');
        $this->assertSame(2, $ticket->assignments()->count());
    }

    public function test_requester_can_reopen_only_within_the_window(): void
    {
        $ticket = $this->assignedTicket();
        $ticket->update(['status' => 'closed', 'closed_at' => now()->subDays(13), 'resolved_at' => now()->subDays(13)]);
        $this->move($this->employee, $ticket, 'reopened', 'It is back')->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(1, $ticket->reopened_count);
        $this->assertNull($ticket->closed_at);
        $this->assertTrue($ticket->due_at->isFuture());

        $ticket->update(['status' => 'closed', 'closed_at' => now()->subDays(15)]);
        $this->move($this->employee, $ticket, 'reopened', 'Again')->assertSessionHasErrors('status');
        $this->move($this->manager, $ticket, 'reopened', 'Again')->assertSessionHasNoErrors();
    }

    public function test_critical_ticket_alerts_managers_and_administrators(): void
    {
        $elsewhere = $this->person('office-manager', $this->otherOffice);
        $ticket = $this->ticket(changes: ['priority' => 'critical']);

        $this->assertSame(["Critical ticket {$ticket->ticket_no}"], $this->titles($this->manager));
        $this->assertSame(["Critical ticket {$ticket->ticket_no}"], $this->titles($this->admin()));
        $this->assertSame([], $this->titles($elsewhere));
        $this->assertEqualsWithDelta(4, $ticket->created_at->diffInHours($ticket->due_at), 0.01);
    }

    public function test_mail_is_queued_only_when_switched_on(): void
    {
        config(['queue.default' => 'database']);
        $this->ticket(changes: ['priority' => 'critical']);
        $this->assertDatabaseCount('jobs', 0);

        config(['ticketing.mail_enabled' => true]);
        $this->ticket(changes: ['priority' => 'critical']);
        $this->assertDatabaseCount('jobs', 2); // the manager and the administrator
        $this->artisan('queue:work --stop-when-empty')->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertCount(2, app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_triage_changes_priority_target_and_history(): void
    {
        $ticket = $this->ticket();
        $data = ['priority' => 'high', 'category_id' => $ticket->category_id];
        $this->step($this->employee, $ticket, 'triage', $data)->assertForbidden();
        $this->step($this->manager, $ticket, 'triage', $data)->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(24, $ticket->created_at->diffInHours($ticket->refresh()->due_at), 0.01);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $ticket->id, 'note' => 'Priority changed from Medium to High']);
    }

    public function test_hourly_command_reports_overdue_once_and_closes_old_resolved_tickets(): void
    {
        $late = $this->assignedTicket();
        $late->update(['due_at' => now()->subHour()]);
        $old = $this->assignedTicket();
        $old->update(['status' => 'resolved', 'resolved_at' => now()->subDays(8)]);
        $recent = $this->assignedTicket();
        $recent->update(['status' => 'resolved', 'resolved_at' => now()->subDays(6)]);

        $this->artisan('ticketing:run')->assertSuccessful();
        $this->artisan('ticketing:run')->assertSuccessful();

        $this->assertCount(1, array_keys($this->titles($this->officer), "{$late->ticket_no} is overdue"));
        $this->assertSame(TicketStatus::Closed, $old->refresh()->status);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $old->id, 'to_status' => 'closed', 'changed_by' => null]);
        $this->assertSame(TicketStatus::Resolved, $recent->refresh()->status);
    }
}
