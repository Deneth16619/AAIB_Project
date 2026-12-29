<?php

namespace Database\Seeders\Inventory;

use App\Enums\OfficeType;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Sample offices and one user per role. Their password is ADMIN_PASSWORD from .env. */
class StaffSampleSeeder extends Seeder
{
    /** Email name => name, role, office code. */
    private const USERS = [
        'storekeeper' => ['Head Office Store Keeper', 'store-keeper', 'HO'],
        'manager' => ['Head Office Manager', 'office-manager', 'HO'],
        'technician' => ['Head Office Technician', 'technician', 'HO'],
        'employee' => ['Head Office Employee', 'employee', 'HO'],
        'kandy.storekeeper' => ['Kandy Store Keeper', 'store-keeper', 'KDY'],
        'kandy.manager' => ['Kandy Manager', 'office-manager', 'KDY'],
    ];

    public function run(): void
    {
        $head = Office::where('code', 'HO')->sole();
        $region = Office::firstOrCreate(['code' => 'CEN'], [
            'name' => 'Central Regional Office', 'type' => OfficeType::Regional, 'parent_id' => $head->id,
        ]);
        Office::firstOrCreate(['code' => 'KDY'], [
            'name' => 'Kandy Branch', 'type' => OfficeType::Branch, 'parent_id' => $region->id,
        ]);

        $password = config('aaib.admin.password') ?: Str::password(16);

        foreach (self::USERS as $email => [$name, $role, $office]) {
            $user = User::firstOrCreate(['email' => "$email@aaib.test"], [
                'name' => $name,
                'password' => $password,
                'office_id' => Office::where('code', $office)->value('id'),
            ]);
            $user->roles()->syncWithoutDetaching(Role::where('slug', $role)->pluck('id'));
        }
    }
}
