<?php

return [
    'title' => 'Core',
    'items' => [
        ['label' => 'Users', 'route' => 'core.users.index', 'permission' => 'users.view'],
        ['label' => 'Roles', 'route' => 'core.roles.index', 'permission' => 'roles.manage'],
        ['label' => 'Offices', 'route' => 'core.offices.index', 'permission' => 'offices.view'],
        ['label' => 'Departments', 'route' => 'core.departments.index', 'permission' => 'departments.view'],
        ['label' => 'Approvals', 'route' => 'core.approvals.index', 'permission' => 'approvals.view'],
        ['label' => 'Audit logs', 'route' => 'core.audit-logs.index', 'permission' => 'audit_logs.view'],
        ['label' => 'Login history', 'route' => 'core.login-history.index', 'permission' => 'audit_logs.view'],
        ['label' => 'Settings', 'route' => 'core.settings.index', 'permission' => 'settings.manage'],
    ],
];
