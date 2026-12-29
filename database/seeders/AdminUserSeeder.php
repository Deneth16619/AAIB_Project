<?php

namespace Database\Seeders;

use App\Enums\OfficeType;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $headOffice = Office::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Head Office', 'type' => OfficeType::Head],
        );

        $email = config('aaib.admin.email');
        $password = config('aaib.admin.password') ?: Str::password(16, symbols: false);

        $admin = User::firstOrCreate(['email' => $email], [
            'name' => 'System Administrator',
            'password' => $password,
            'office_id' => $headOffice->id,
        ]);

        $admin->roles()->syncWithoutDetaching(Role::where('slug', 'administrator')->pluck('id'));

        if ($admin->wasRecentlyCreated && ! config('aaib.admin.password')) {
            $this->command?->warn("Admin login: $email / $password (shown only once)");
        }
    }
}
