<?php

// Permission => label and the roles that get it by default. Administrator always gets all.
// After adding one, run: php artisan db:seed
return [
    'items.view' => ['label' => 'View items', 'roles' => ['office-manager', 'store-keeper', 'technician']],
    'items.manage' => ['label' => 'Manage items', 'roles' => ['store-keeper']],
    'categories.view' => ['label' => 'View categories', 'roles' => ['office-manager', 'store-keeper']],
    'categories.manage' => ['label' => 'Manage categories', 'roles' => ['store-keeper']],
    'stock.view' => ['label' => 'View stock', 'roles' => ['office-manager', 'store-keeper']],
    'stock.manage' => ['label' => 'Manage stock', 'roles' => ['store-keeper']],
    'stock.all_offices' => ['label' => 'Work with stock in every office', 'roles' => []],
    'transfers.view' => ['label' => 'View transfers', 'roles' => ['office-manager', 'store-keeper']],
    'transfers.manage' => ['label' => 'Manage transfers', 'roles' => ['store-keeper']],
    'assets.view' => ['label' => 'View assets', 'roles' => ['office-manager', 'store-keeper', 'technician']],
    'assets.manage' => ['label' => 'Manage assets', 'roles' => ['store-keeper']],
    'qr_codes.view' => ['label' => 'View QR codes', 'roles' => ['store-keeper', 'technician']],
    'qr_codes.manage' => ['label' => 'Manage QR codes', 'roles' => ['store-keeper']],
    'inventory_reports.view' => ['label' => 'View inventory reports', 'roles' => ['office-manager', 'store-keeper']],
];
