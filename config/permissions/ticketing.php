<?php

// Permission => label and the roles that get it by default. Administrator always gets all.
// After adding one, run: php artisan db:seed
return [
    // Everyone sees their own tickets. The other *.view_* permissions widen that.
    'tickets.view' => ['label' => 'View tickets', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'tickets.view_office' => ['label' => 'View all tickets of the own office', 'roles' => ['office-manager']],
    'tickets.view_all' => ['label' => 'View tickets of every office', 'roles' => []],
    'tickets.create' => ['label' => 'Create tickets', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'tickets.assign' => ['label' => 'Assign, triage and reject tickets', 'roles' => ['office-manager']],
    'tickets.work' => ['label' => 'Be assigned tickets', 'roles' => ['technician']],
    'tickets.manage' => ['label' => 'Update tickets and use internal notes', 'roles' => ['office-manager', 'technician']],
    'ticket_categories.manage' => ['label' => 'Manage ticket categories', 'roles' => []],
    'ticket_comments.view' => ['label' => 'View ticket comments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_comments.create' => ['label' => 'Add ticket comments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_attachments.view' => ['label' => 'View ticket attachments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_attachments.create' => ['label' => 'Add ticket attachments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'maintenance.view' => ['label' => 'View maintenance', 'roles' => ['office-manager', 'technician']],
    'maintenance.view_all' => ['label' => 'View maintenance of every office', 'roles' => []],
    'maintenance.manage' => ['label' => 'Manage maintenance', 'roles' => ['technician']],
    'maintenance.assign' => ['label' => 'Assign technicians and manage schedules', 'roles' => ['office-manager']],
    'maintenance_parts.approve' => ['label' => 'Approve spare parts', 'roles' => ['office-manager']],
    'ticket_reports.view' => ['label' => 'View ticket reports', 'roles' => ['office-manager', 'technician']],
];
