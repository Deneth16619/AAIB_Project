<?php

// Permission => label and the roles that get it by default. Administrator always gets all.
// After adding one, run: php artisan db:seed
return [
    'profile.edit' => ['label' => 'Edit own profile and password', 'roles' => ['office-manager', 'store-keeper', 'technician', 'employee']],
    'users.view' => ['label' => 'View users', 'roles' => ['office-manager']],
    'users.manage' => ['label' => 'Manage users', 'roles' => []],
    'registrations.approve' => ['label' => 'Approve or reject registrations', 'roles' => []],
    'roles.manage' => ['label' => 'Manage roles and permissions', 'roles' => []],
    'offices.view' => ['label' => 'View offices', 'roles' => ['office-manager']],
    'offices.manage' => ['label' => 'Manage offices', 'roles' => []],
    'departments.view' => ['label' => 'View departments', 'roles' => ['office-manager']],
    'departments.manage' => ['label' => 'Manage departments', 'roles' => []],
    'approvals.view' => ['label' => 'View approvals', 'roles' => ['office-manager', 'store-keeper']],
    'approvals.decide' => ['label' => 'Approve or reject requests', 'roles' => ['office-manager']],
    'approvals.decide_any' => ['label' => 'Decide any request, in every office', 'roles' => []],
    'audit_logs.view' => ['label' => 'View audit logs and login history', 'roles' => []],
    'settings.manage' => ['label' => 'Manage settings', 'roles' => []],
];
