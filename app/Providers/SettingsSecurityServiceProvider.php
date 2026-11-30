<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/** Settings rebuild (Sep 30 2026): Change-history observers. */
class SettingsSecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        \App\Support\SettingsAudit::boot();
    }
}
