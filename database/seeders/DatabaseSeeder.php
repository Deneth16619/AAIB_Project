<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Safe to run again: it adds what is missing and keeps existing passwords. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            AdminUserSeeder::class,
            TicketCategorySeeder::class,
        ]);
    }
}
