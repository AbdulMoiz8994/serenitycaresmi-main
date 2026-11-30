<?php

// Test helper for the local seeded application only. Never expose this as a route.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! $app->environment('local')) {
    fwrite(STDERR, "Authenticator helper requires APP_ENV=local.\n");
    exit(1);
}

$email = getenv('PLAYWRIGHT_AUTH_EMAIL');
$allowed = ['super@serenitycaresmi.com', 'admin@serenitycaresmi.com', 'staff@serenitycaresmi.com', 'caregiver@serenitycaresmi.com'];
if (! in_array($email, $allowed, true)) {
    fwrite(STDERR, "Only local seeded test accounts are supported.\n");
    exit(1);
}

$user = App\Models\User::where('email', $email)->firstOrFail();
$step = App\Support\Totp::step();
$available = filled($user->two_factor_secret) && $step > (int) $user->two_factor_last_step;
echo json_encode(['code' => $available ? App\Support\Totp::code($user->two_factor_secret, $step) : null]);
