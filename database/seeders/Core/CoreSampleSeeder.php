<?php

namespace Database\Seeders\Core;

use App\Enums\ApprovalStatus;
use App\Enums\OfficeType;
use App\Enums\RegistrationStatus;
use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample data for development. New users get ADMIN_PASSWORD from .env. Safe to run again:
 * php artisan db:seed --class="Database\Seeders\Core\CoreSampleSeeder"
 */
class CoreSampleSeeder extends Seeder
{
    /** Code => name, type, parent code. */
    private const OFFICES = [
        'CEN' => ['Central Regional Office', OfficeType::Regional, 'HO'],
        'STH' => ['Southern Regional Office', OfficeType::Regional, 'HO'],
        'KDY' => ['Kandy Branch', OfficeType::Branch, 'CEN'],
        'MTL' => ['Matale Branch', OfficeType::Branch, 'CEN'],
        'GLE' => ['Galle Branch', OfficeType::Branch, 'STH'],
    ];

    /** Office code => department code => name. */
    private const DEPARTMENTS = [
        'HO' => ['FIN' => 'Finance', 'HR' => 'Human Resources', 'IT' => 'Information Technology'],
        'KDY' => ['CLM' => 'Claims', 'SAL' => 'Sales'],
    ];

    /** Email name => name, role, office code, department code. */
    private const USERS = [
        'manager' => ['Head Office Manager', 'office-manager', 'HO', 'FIN'],
        'storekeeper' => ['Head Office Store Keeper', 'store-keeper', 'HO', null],
        'technician' => ['Head Office Technician', 'technician', 'HO', 'IT'],
        'employee' => ['Head Office Employee', 'employee', 'HO', 'HR'],
        'kandy.manager' => ['Kandy Manager', 'office-manager', 'KDY', 'SAL'],
        'kandy.storekeeper' => ['Kandy Store Keeper', 'store-keeper', 'KDY', null],
    ];

    /** People waiting for approval. */
    private const REGISTRATIONS = ['new.employee' => 'New Employee', 'new.technician' => 'New Technician'];

    /** Title => requester, steps, reason. */
    private const APPROVALS = [
        'Buy 5 laptops for Kandy' => ['kandy.storekeeper', ['office-manager', 'administrator'], 'The old laptops no longer start.'],
        'Repair the store room door' => ['storekeeper', ['office-manager'], 'The lock is broken.'],
        'Replace the reception chairs' => ['storekeeper', ['office-manager'], null],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample data is not for production.');

            return;
        }

        foreach (self::OFFICES as $code => [$name, $type, $parent]) {
            Office::firstOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'parent_id' => Office::where('code', $parent)->sole()->id,
            ]);
        }

        $this->seedDepartments();
        $this->seedUsers();
        $this->seedApprovals();
    }

    private function seedApprovals(): void
    {
        $approvals = app(ApprovalService::class);

        foreach (self::APPROVALS as $title => [$requester, $steps, $reason]) {
            if (ApprovalRequest::where('title', $title)->doesntExist()) {
                $approvals->submit(User::where('email', "$requester@aaib.test")->sole(), $title, $steps, reason: $reason);
            }
        }

        // One closed request, for the history.
        $chairs = ApprovalRequest::where('title', 'Replace the reception chairs')->sole();

        if ($chairs->status === ApprovalStatus::Pending) {
            $approvals->reject($chairs, User::where('email', 'manager@aaib.test')->sole(), 'There is no budget this year.');
        }
    }

    private function seedDepartments(): void
    {
        foreach (self::DEPARTMENTS as $office => $departments) {
            foreach ($departments as $code => $name) {
                Department::firstOrCreate(
                    ['office_id' => Office::where('code', $office)->sole()->id, 'code' => $code], ['name' => $name],
                );
            }
        }
    }

    private function seedUsers(): void
    {
        $password = config('aaib.admin.password') ?: Str::password(16);

        foreach (self::USERS as $email => [$name, $role, $officeCode, $departmentCode]) {
            $office = Office::where('code', $officeCode)->sole();
            $user = User::firstOrCreate(['email' => "$email@aaib.test"], [
                'name' => $name,
                'password' => $password,
                'office_id' => $office->id,
                'department_id' => $departmentCode ? $office->departments()->where('code', $departmentCode)->sole()->id : null,
            ]);
            $user->roles()->syncWithoutDetaching(Role::where('slug', $role)->pluck('id'));
        }

        foreach (self::REGISTRATIONS as $email => $name) {
            $user = User::firstOrNew(['email' => "$email@aaib.test"], ['name' => $name, 'password' => $password, 'is_active' => false]);

            if (! $user->exists) {
                $user->forceFill(['registration_status' => RegistrationStatus::Pending])->save();
            }
        }
    }
}
