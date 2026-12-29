<?php

return [
    'title' => 'Ticketing',
    'items' => [
        ['label' => 'Tickets', 'route' => 'ticketing.tickets.index', 'permission' => 'tickets.view'],
        ['label' => 'Comments', 'route' => 'ticketing.comments.index', 'permission' => 'ticket_comments.view'],
        ['label' => 'Attachments', 'route' => 'ticketing.attachments.index', 'permission' => 'ticket_attachments.view'],
        ['label' => 'Maintenance', 'route' => 'ticketing.maintenance.index', 'permission' => 'maintenance.view'],
        ['label' => 'Ticket reports', 'route' => 'ticketing.reports.index', 'permission' => 'ticket_reports.view'],
    ],
];
