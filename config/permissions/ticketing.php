<?php

// Permission => label and the roles that get it by default. Administrator always gets all.
// After adding one, run: php artisan db:seed
return [
    'tickets.view' => ['label' => 'View tickets', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'tickets.create' => ['label' => 'Create tickets', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'tickets.manage' => ['label' => 'Assign and update tickets', 'roles' => ['office-manager', 'technician']],
    'ticket_comments.view' => ['label' => 'View ticket comments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_comments.create' => ['label' => 'Add ticket comments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_attachments.view' => ['label' => 'View ticket attachments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'ticket_attachments.create' => ['label' => 'Add ticket attachments', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'maintenance.view' => ['label' => 'View maintenance', 'roles' => ['office-manager', 'technician']],
    'maintenance.manage' => ['label' => 'Manage maintenance', 'roles' => ['technician']],
    'ticket_reports.view' => ['label' => 'View ticket reports', 'roles' => ['office-manager', 'technician']],
];
