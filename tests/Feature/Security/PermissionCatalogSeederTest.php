<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

it('provisions current owner permissions used by caregiver pages', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = $this->createUser(User::ROLE_ADMIN);

    expect($user->hasPermission('view_caregivers'))->toBeTrue()
        ->and($user->hasPermission('view_clients'))->toBeTrue();
});

it('preserves custom and catalog grants when baseline roles are seeded again', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $role = Role::where('name', User::ROLE_STAFF)->firstOrFail();
    $custom = Permission::create(['name' => 'Custom report', 'slug' => 'custom_report', 'module' => 'Reports']);
    $catalog = Permission::where('slug', 'view_caregivers')->firstOrFail();
    $role->permissions()->syncWithoutDetaching([$custom->id, $catalog->id]);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect($role->permissions()->where('slug', 'custom_report')->exists())->toBeTrue()
        ->and($role->permissions()->where('slug', 'view_caregivers')->exists())->toBeTrue();
});
