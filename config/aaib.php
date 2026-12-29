<?php

return [
    'roles' => [
        'administrator' => 'Administrator',
        'office-manager' => 'Office Manager',
        'store-keeper' => 'Store Keeper',
        'technician' => 'Technician',
        'employee' => 'Employee',
    ],

    // Used once by the seeder to create the first admin.
    'admin' => [
        'email' => env('ADMIN_EMAIL', 'admin@aaib.test'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
