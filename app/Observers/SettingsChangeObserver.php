<?php

namespace App\Observers;

use App\Support\SettingsAudit;
use Illuminate\Database\Eloquent\Model;

/** Feeds Settings › Change history (Sep 30 2026). */
class SettingsChangeObserver
{
    public function created(Model $model): void
    {
        SettingsAudit::record($model, 'created');
    }

    public function updated(Model $model): void
    {
        SettingsAudit::record($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        SettingsAudit::record($model, 'deleted');
    }
}
