<?php

// Rules of the ticketing and maintenance module. Change behaviour here, not in the services.
return [
    /*
     * Workflow: from => [to => who may do it].
     *   manager   - holds tickets.assign for the ticket's office
     *   officer   - the officer the ticket is assigned to
     *   requester - the person who raised it
     *   system    - the hourly ticketing:run command
     * "assigned" is only reached through the assignment form.
     */
    'transitions' => [
        'submitted' => ['assigned' => ['manager'], 'rejected' => ['manager']],
        'assigned' => ['in_progress' => ['officer', 'manager'], 'pending' => ['officer', 'manager'], 'rejected' => ['manager']],
        'in_progress' => ['resolved' => ['officer', 'manager'], 'pending' => ['officer', 'manager'], 'assigned' => ['manager']],
        'pending' => ['in_progress' => ['officer', 'manager'], 'assigned' => ['manager']],
        'resolved' => ['closed' => ['requester', 'manager', 'system'], 'reopened' => ['requester', 'manager']],
        'closed' => ['reopened' => ['requester', 'manager']],
        'reopened' => ['in_progress' => ['officer', 'manager'], 'assigned' => ['manager']],
        'rejected' => ['reopened' => ['manager']],
    ],

    // These need a written reason. Resolving always needs the resolution details.
    'reason_required' => ['pending', 'rejected', 'reopened'],

    // Days after closing in which the requester may still reopen. Managers are not limited.
    'reopen_window_days' => 14,

    // Resolved tickets close after this many days without a reply. 0 turns it off.
    'auto_close_days' => 7,

    // Target resolution time in calendar hours. Starting values: confirm them with AAIB.
    'sla_hours' => ['critical' => 4, 'high' => 24, 'medium' => 72, 'low' => 120],

    // Roles told about every critical ticket, besides the managers of its office.
    'critical_roles' => ['administrator'],

    // Kinds of notification that are also e-mailed. In-app notifications are always written.
    'mail_enabled' => env('TICKETING_MAIL', false),
    'mail_kinds' => ['critical', 'assigned', 'overdue', 'maintenance_overdue'],

    'attachments' => [
        'disk' => 'local', // storage/app/private, never reachable by URL
        'max_files' => 5,
        'max_kilobytes' => 5120,
        // Extension => MIME types accepted for it, detected from the file's content.
        'types' => [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'txt' => ['text/plain'],
        ],
    ],

    // Role named in the shared approval step for spare parts.
    'parts_approver_role' => 'office-manager',

    'asset_conditions' => ['Good', 'Fair', 'Poor', 'Damaged', 'Under Repair', 'Disposed'],

    /*
     * Member 02's tables: our name => real column name. Columns that do not exist are ignored,
     * and while a table is missing the pages say that it is not connected.
     */
    'assets' => [
        'table' => 'assets',
        'columns' => [
            'id' => 'id', 'tag' => 'asset_tag', 'name' => 'name', 'serial' => 'serial_number',
            'condition' => 'condition', 'status' => 'status', 'officeId' => 'office_id', 'warranty' => 'warranty_expiry',
        ],
    ],
    'items' => [
        'table' => 'inventory_items',
        'columns' => ['id' => 'id', 'code' => 'item_code', 'name' => 'name', 'unit' => 'unit', 'unitCost' => 'unit_cost', 'available' => 'quantity'],
    ],

    'per_page' => 15,
];
