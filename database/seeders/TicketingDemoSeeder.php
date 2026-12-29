<?php

namespace Database\Seeders;

use App\Enums\OfficeType;
use App\Enums\Ticketing\TicketPriority;
use App\Enums\Ticketing\TicketStatus;
use App\Models\Department;
use App\Models\Office;
use App\Models\Role;
use App\Models\Ticketing\TicketCategory;
use App\Models\User;
use App\Services\Ticketing\MaintenanceService;
use App\Services\Ticketing\ScheduleService;
use App\Services\Ticketing\TicketService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Example people and tickets for trying the module on a development computer:
 *     php artisan db:seed --class=TicketingDemoSeeder
 * Every demo account uses the password "password", so it refuses to run in production.
 */
class TicketingDemoSeeder extends Seeder
{
    public function run(TicketService $tickets, MaintenanceService $maintenance, ScheduleService $schedules): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be added in production.');
        }
        if (User::where('email', 'employee@demo.test')->exists()) {
            $this->command?->warn('The demo data is already there.');

            return;
        }

        $office = Office::firstOrCreate(['code' => 'HO'], ['name' => 'Head Office', 'type' => OfficeType::Head]);
        $it = Department::firstOrCreate(['office_id' => $office->id, 'code' => 'IT'], ['name' => 'IT']);
        $works = Department::firstOrCreate(['office_id' => $office->id, 'code' => 'MNT'], ['name' => 'Maintenance']);
        $claims = Department::firstOrCreate(['office_id' => $office->id, 'code' => 'CLM'], ['name' => 'Claims']);

        $manager = $this->person('Demo Manager', 'manager', 'office-manager', $office, null);
        $itOfficer = $this->person('Demo IT Officer', 'it', 'technician', $office, $it);
        $worksOfficer = $this->person('Demo Maintenance Officer', 'maintenance', 'technician', $office, $works);
        $employee = $this->person('Demo Employee', 'employee', 'employee', $office, $claims);

        $new = fn (string $subject, string $category, TicketPriority $priority, string $text) => $this->as($employee, fn () => $tickets->create($employee, [
            'subject' => $subject, 'description' => $text, 'priority' => $priority->value, 'category_id' => TicketCategory::where('name', $category)->value('id'),
        ]));

        $new('Cannot open the claims spreadsheet', 'Software Issues', TicketPriority::Medium, 'Excel closes as soon as I open the monthly claims file.');
        $new('No network on the second floor', 'Network Problems', TicketPriority::Critical, 'All computers in Claims lost their connection this morning.');

        $printer = $new('Printer jams on every page', 'Printer Problems', TicketPriority::High, 'The shared printer next to Claims jams with every document.');
        $this->as($manager, fn () => $tickets->assign($manager, $printer, $itOfficer->id, null, 'Please check the rollers first.'));
        $this->as($itOfficer, fn () => $tickets->changeStatus($itOfficer, $printer, TicketStatus::InProgress));
        $this->as($itOfficer, fn () => $tickets->comment($itOfficer, $printer, 'I will come by at two this afternoon.'));
        $this->as($itOfficer, fn () => $tickets->comment($itOfficer, $printer, 'The rollers are worn. A replacement is needed.', true));
        $job = $this->as($itOfficer, fn () => $maintenance->create($itOfficer, ['title' => 'Replace printer rollers', 'ticket_id' => $printer->id, 'technician_id' => $itOfficer->id]));
        $this->as($itOfficer, fn () => $maintenance->start($itOfficer, $job));
        $this->as($itOfficer, fn () => $maintenance->addEntry($itOfficer, $job, 'inspection', 'Both pickup rollers are worn smooth.'));

        $light = $new('Ceiling light flickers', 'Electrical Issues', TicketPriority::Low, 'The light above my desk flickers all day.');
        $this->as($manager, fn () => $tickets->assign($manager, $light, null, $works->id));

        $mail = $new('Forgot my e-mail password', 'IT Support', TicketPriority::Medium, 'I cannot sign in to my mailbox.');
        $this->as($manager, fn () => $tickets->assign($manager, $mail, $itOfficer->id, null));
        $this->as($itOfficer, fn () => $tickets->changeStatus($itOfficer, $mail, TicketStatus::InProgress));
        $this->as($itOfficer, fn () => $tickets->changeStatus($itOfficer, $mail, TicketStatus::Resolved, 'Password reset and sign-in checked together.'));

        $this->as($manager, function () use ($schedules, $manager, $itOfficer, $worksOfficer) {
            $schedules->save($manager, ['title' => 'Server room cleaning and check', 'frequency' => 'monthly', 'interval_count' => 1, 'start_date' => today()->addDays(2)->toDateString(), 'lead_days' => 5, 'technician_id' => $itOfficer->id]);
            $schedules->save($manager, ['title' => 'Generator test run', 'frequency' => 'weekly', 'interval_count' => 1, 'start_date' => today()->subDay()->toDateString(), 'lead_days' => 2, 'technician_id' => $worksOfficer->id]);
        });

        $this->command?->info('Demo accounts (password "password"): manager@demo.test, it@demo.test, maintenance@demo.test, employee@demo.test');
    }

    private function person(string $name, string $mailbox, string $role, Office $office, ?Department $department): User
    {
        $user = User::create(['name' => $name, 'email' => "$mailbox@demo.test", 'password' => 'password', 'office_id' => $office->id, 'department_id' => $department?->id]);
        $user->roles()->attach(Role::where('slug', $role)->sole());

        return $user;
    }

    /** Runs $work signed in as $user, so the audit log names the right person. */
    private function as(User $user, callable $work): mixed
    {
        auth()->setUser($user);
        try {
            return $work();
        } finally {
            auth()->forgetUser();
        }
    }
}
