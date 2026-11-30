<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InboxSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['value' => 'array'];

    public static function get(?int $orgId, string $key, $default = null)
    {
        $row = static::query()->where('organization_id', $orgId)->where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    public static function put(?int $orgId, string $key, $value): void
    {
        static::query()->updateOrCreate(['organization_id' => $orgId, 'key' => $key], ['value' => $value]);
    }
}
