<?php

namespace App\Providers;

use App\Contracts\Ticketing\AssetRegister;
use App\Contracts\Ticketing\StockService;
use App\Models\ApprovalRequest;
use App\Models\Ticketing\MaintenancePart;
use App\Services\Ticketing\PartService;
use App\Services\Ticketing\ReadOnlyStock;
use App\Services\Ticketing\TableAssetRegister;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class TicketingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // bindIf: Member 02's own bindings win, whichever provider is loaded first.
        $this->app->bindIf(AssetRegister::class, TableAssetRegister::class);
        $this->app->bindIf(StockService::class, ReadOnlyStock::class);
    }

    public function boot(): void
    {
        ApprovalRequest::updated(function (ApprovalRequest $approval) {
            if ($approval->wasChanged('status') && $approval->approvable_type === (new MaintenancePart)->getMorphClass()) {
                app(PartService::class)->syncFromApproval($approval);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('ticketing:run')->hourly()->withoutOverlapping();
        });
    }
}
