<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;

it('refuses demo seeding outside explicit non-production environments without changing accounts', function (string $environment) {
    $user = User::factory()->create([
        'email' => 'super@serenitycaresmi.com',
        'password' => Hash::make('unique-existing-password'),
        'is_active' => false,
    ]);
    $original = $user->fresh()->getRawOriginal();
    $organizations = Organization::count();
    app()->detectEnvironment(fn () => $environment);

    try {
        expect(fn () => (new UserSeeder)->run())->toThrow(RuntimeException::class, 'restricted');
        expect($user->fresh()->getRawOriginal())->toBe($original)
            ->and(User::count())->toBe(1)
            ->and(Organization::count())->toBe($organizations);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
})->with(['production', 'unknown']);

it('still provisions demo accounts in testing', function () {
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $this->seed(UserSeeder::class);

    expect(User::where('email', 'admin@serenitycaresmi.com')->exists())->toBeTrue()
        ->and(User::where('email', 'caregiver@serenitycaresmi.com')->exists())->toBeTrue();
});

it('refuses the root demo seeder before creating organizations or users in production', function () {
    $organizations = Organization::count();
    $users = User::count();
    app()->detectEnvironment(fn () => 'production');

    try {
        expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class, 'restricted');
        expect(Organization::count())->toBe($organizations)
            ->and(User::count())->toBe($users);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});
