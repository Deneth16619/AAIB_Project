<?php

return [
    'title' => 'Ticketing',
    'items' => [
        ['label' => 'Service desk', 'route' => 'ticketing.desk.index', 'permission' => 'tickets.view'],
        ['label' => 'Tickets', 'route' => 'ticketing.tickets.index', 'permission' => 'tickets.view'],
        ['label' => 'My tickets', 'route' => 'ticketing.my-tickets.index', 'permission' => 'tickets.create'],
        ['label' => 'Assigned tickets', 'route' => 'ticketing.assigned.index', 'permission' => 'tickets.work'],
        ['label' => 'Comments', 'route' => 'ticketing.comments.index', 'permission' => 'ticket_comments.view'],
        ['label' => 'Attachments', 'route' => 'ticketing.attachments.index', 'permission' => 'ticket_attachments.view'],
        ['label' => 'Maintenance', 'route' => 'ticketing.maintenance.index', 'permission' => 'maintenance.view'],
        ['label' => 'Maintenance schedule', 'route' => 'ticketing.schedules.index', 'permission' => 'maintenance.view'],
        ['label' => 'Ticket reports', 'route' => 'ticketing.reports.index', 'permission' => 'ticket_reports.view'],
        ['label' => 'Ticket categories', 'route' => 'ticketing.categories.index', 'permission' => 'ticket_categories.manage'],
    ],
];
