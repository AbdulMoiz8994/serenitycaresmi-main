<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\Concerns\SeedsOrganizationContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    use SeedsOrganizationContext;

    /**
     * Seeds demo accounts for local/staging only.
     *
     * Never run against production: these accounts have known demo passwords.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'staging', 'testing'])) {
            throw new \RuntimeException('Demo UserSeeder is restricted to local, staging, and testing environments. Provision production staff through the account invitation flow.');
        }

        $org = $this->organization();
        $location = $this->location();

        User::updateOrCreate(
            ['email' => 'super@serenitycaresmi.com'],
            [
                'name' => 'System Super Admin',
                'password' => Hash::make('super123'),
                'role' => User::ROLE_SUPER_ADMIN,
                'organization_id' => null,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@serenitycaresmi.com'],
            [
                'name' => 'Agency Admin',
                'password' => Hash::make('admin123'),
                'role' => User::ROLE_ADMIN,
                'organization_id' => $org->id,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'staff@serenitycaresmi.com'],
            [
                'name' => 'Office Coordinator',
                'password' => Hash::make('staff123'),
                'role' => User::ROLE_STAFF,
                'organization_id' => $org->id,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'caregiver@serenitycaresmi.com'],
            [
                'name' => 'Test Caregiver',
                'password' => Hash::make('care123'),
                'role' => User::ROLE_EMPLOYEE,
                'organization_id' => $org->id,
                'is_active' => true,
            ]
        );

        // Second caregiver login — lets the mobile team test two-sided chat and
        // click-to-call from two accounts. Linked to an employee in EmployeeSeeder.
        User::updateOrCreate(
            ['email' => 'caregiver2@serenitycaresmi.com'],
            [
                'name' => 'Second Caregiver',
                'password' => Hash::make('care123'),
                'role' => User::ROLE_EMPLOYEE,
                'organization_id' => $org->id,
                'is_active' => true,
            ]
        );

        // Local demo accounts with full access (Super Admin + every permission
        // override). Listed in TWO_FACTOR_EXEMPT_EMAILS so login skips 2FA.
        foreach ([
            ['email' => 'data_dev@vc.com', 'name' => 'Data Dev'],
            ['email' => 'umair_dev@vc.com', 'name' => 'Umair Dev'],
        ] as $dev) {
            $user = User::updateOrCreate(
                ['email' => $dev['email']],
                [
                    'name' => $dev['name'],
                    'password' => Hash::make('password'),
                    'role' => User::ROLE_SUPER_ADMIN,
                    'organization_id' => $org->id,
                    'is_active' => true,
                ]
            );
            $user->forceFill([
                'two_factor_required' => 0,
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
            ])->save();
            $this->grantAllPermissions($user);
        }

        User::whereNotNull('id')->each(function (User $user) use ($location) {
            if ($user->role !== User::ROLE_SUPER_ADMIN) {
                $user->locations()->syncWithoutDetaching([$location->id]);
            }
        });

        $this->command?->info('Users seeded (demo credentials — not for production use).');
    }

    /** Ensure a local/staging account can use every permission slug (incl. run_payroll). */
    protected function grantAllPermissions(User $user): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('permission_user')
            || ! \Illuminate\Support\Facades\Schema::hasTable('permissions')) {
            return;
        }

        Access::clearOverrides($user);
        $now = now();
        $rows = Permission::query()->pluck('id')->map(fn ($id) => [
            'user_id' => $user->id,
            'permission_id' => $id,
            'granted' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();
        if ($rows !== []) {
            DB::table('permission_user')->insert($rows);
        }
        Access::forget($user->id);
    }
}
