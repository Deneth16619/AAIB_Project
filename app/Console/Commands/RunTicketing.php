<?php

namespace App\Console\Commands;

use App\Services\Ticketing\ScheduleService;
use App\Services\Ticketing\TicketService;
use Illuminate\Console\Command;

class RunTicketing extends Command
{
    protected $signature = 'ticketing:run';

    protected $description = 'Send overdue and maintenance alerts, and close resolved tickets nobody replied to';

    public function handle(TicketService $tickets, ScheduleService $schedules): int
    {
        $this->line("Overdue tickets reported: {$tickets->notifyOverdue()}");
        $this->line("Maintenance alerts sent: {$schedules->sendAlerts()}");
        $this->line("Tickets closed: {$tickets->autoClose()}");

        return self::SUCCESS;
    }
}
