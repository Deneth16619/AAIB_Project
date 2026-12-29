# Ticketing and maintenance (Member 03)

## Set up

After merging this branch:

```sh
composer install
npm install
php artisan migrate --seed
```

For example people and tickets on a development computer:

```sh
php artisan db:seed --class=TicketingDemoSeeder
```

It adds `employee@demo.test`, `manager@demo.test`, `it@demo.test` and `maintenance@demo.test`, all with the password `password`. It refuses to run in production.

On the server, run `php artisan schedule:run` every minute (cron or Windows Task Scheduler). Once an hour this starts `ticketing:run`, which:

- reports overdue tickets, once each
- sends upcoming and overdue maintenance alerts, once per due date
- closes resolved tickets after 7 days without a reply

E-mail is off. To use it, configure `MAIL_*`, set `TICKETING_MAIL=true` in `.env` and run `php artisan queue:work`. Notifications inside the application always work.

## Where things are

| Part | Place |
| --- | --- |
| Workflow, target times, file types, asset columns | `config/ticketing.php` |
| Who may see and do what | `app/Policies/Ticketing` and the `visibleTo` scopes in `app/Models/Ticketing` |
| All changes to data | `app/Services/Ticketing` |
| Connection to Member 02 | `app/Contracts/Ticketing` |
| Pages, styles and script | `resources/views/ticketing`, `resources/css/ticketing.css`, `resources/js/ticketing.js` |

Always change tickets and maintenance records through the services. They lock the row, check the rules again, and write the history, audit log and notifications in one transaction.

## Ticket workflow

| From | To | Who |
| --- | --- | --- |
| Submitted | Assigned, Rejected | manager |
| Assigned | In progress, Pending | officer, manager |
| Assigned | Rejected | manager |
| In progress | Pending, Resolved | officer, manager |
| Pending | In progress | officer, manager |
| In progress, Pending, Reopened | Assigned (reassignment) | manager |
| Resolved | Closed | requester, manager, or automatically |
| Resolved, Closed | Reopened | requester (up to 14 days after closing), manager |
| Reopened | In progress | officer, manager |
| Rejected | Reopened | manager |

Pending, Rejected and Reopened need a reason. Resolved needs the resolution, and is refused while linked maintenance work is open.

The target times are 4, 24, 72 and 120 calendar hours for critical, high, medium and low. They are starting values that AAIB still has to confirm.

## Who sees what

| Role | Tickets | Maintenance |
| --- | --- | --- |
| Employee, store keeper | own | none |
| Technician (IT or maintenance officer, by department) | own, assigned to them or to their department | requested by or assigned to them |
| Office manager | all of the own office; assigns them | all of the own office; assigns technicians, plans schedules, approves parts |
| Administrator | all | all |

For a central service desk, give a role `tickets.view_all` and `maintenance.view_all` as well as the `assign` permissions. Internal notes need `tickets.manage` and are never shown to a requester without it.

## For Member 01

- Spare part requests create an `approval_requests` row with one step for the office manager. If your approvals page changes the `status` of the request through the model (`$approval->update([...])`), the part follows. A query-builder update does not fire the event. Save the step first, so that the name and comment of the approver are taken over.
- This module adds Laravel's standard `notifications` table. Use it with `$user->notify()`; do not create it again.
- The shared menu, permissions, roles, audit log and layout are used as they are.

## For Member 02

**Assets and items** are read from `assets` and `inventory_items`. If your column names differ, change them in `config/ticketing.php`. Until the tables exist, the pages say that the register is not connected.

**Stock** is never written by this module. Parts can be requested and approved, but not issued, until you implement `App\Contracts\Ticketing\StockService` and bind it in a service provider:

```php
$this->app->bind(StockService::class, InventoryStockService::class);
```

`tests/Feature/Ticketing/Fixtures/FakeStock.php` is a small working example. `issue()` and `returnStock()` run inside our transaction: throw an exception to refuse.

**Asset condition** is written to `assets.condition` when work is completed. If you have a service for that, bind your own `AssetRegister` in the same way.

**Foreign keys:** once both tables are on `main`, add a migration for `tickets.asset_id`, `maintenance_records.asset_id`, `maintenance_schedules.asset_id` and `maintenance_parts.inventory_item_id`.

## Tables

The ten tables of the specification, and two more: `maintenance_logs`, so that inspections, repairs and costs are only ever added and never overwritten, and `notifications`.

## Testing

```sh
php artisan test tests/Feature/Ticketing
```

To try it by hand with the demo accounts:

1. **employee:** create a ticket with a photo.
2. **manager:** open it from the notification and assign it to the IT officer.
3. **it:** start work, write an internal note, create a maintenance request, start it and record an inspection.
4. **it:** complete the maintenance, then resolve the ticket.
5. **employee:** check that the internal note is not visible, rate the service and close the ticket.
6. **manager:** open Ticket reports and export a CSV file.

## Before going live

- Attachments are checked by type, size and content, and stored outside the web root, but not scanned for viruses.
- PHP's `upload_max_filesize` must be at least 5 MB and `post_max_size` at least 25 MB.
