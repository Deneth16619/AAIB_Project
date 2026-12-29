<?php

// Permission => label and the roles that get it by default. Administrator always gets all.
// After adding one, run: php artisan db:seed
return [
    'users.view' => ['label' => 'View users', 'roles' => ['office-manager']],
    'users.manage' => ['label' => 'Manage users', 'roles' => []],
    'offices.view' => ['label' => 'View offices', 'roles' => ['office-manager']],
    'offices.manage' => ['label' => 'Manage offices', 'roles' => []],
    'departments.view' => ['label' => 'View departments', 'roles' => ['office-manager']],
    'departments.manage' => ['label' => 'Manage departments', 'roles' => []],
    'approvals.view' => ['label' => 'View approvals', 'roles' => ['office-manager', 'store-keeper']],
    'approvals.decide' => ['label' => 'Approve or reject requests', 'roles' => ['office-manager']],
    'audit_logs.view' => ['label' => 'View audit logs', 'roles' => []],
    'settings.manage' => ['label' => 'Manage settings', 'roles' => []],
];
