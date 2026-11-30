<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\TotpAuthService;
use App\Support\SettingsAudit;
use App\Support\SettingsMenu;
use App\Support\SettingsUnlock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Settings security (Sep 30 2026): unlock-with-code, Change history, Undo.
 */
class SettingsSecurityController extends Controller
{
    public function __construct(protected TotpAuthService $totp) {}

    /** POST /settings/unlock — authenticator code (or password when no authenticator is set up). */
    public function unlock(Request $request)
    {
        $user = $request->user();
        if (! SettingsMenu::isOwner($user)) {
            return response()->json(['ok' => false, 'message' => 'Only the Owner can unlock Settings.'], 403);
        }
        $request->validate(['code' => ['nullable', 'string', 'max:20'], 'password' => ['nullable', 'string', 'max:200']]);

        if ($this->totp->isEnrolled($user)) {
            $err = $this->totp->attempt($user, (string) $request->input('code', ''), $request);
            if ($err !== null) {
                return response()->json(['ok' => false, 'message' => $err], 422);
            }
        } else {
            $key = 'vx-settings-pw:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return response()->json(['ok' => false, 'message' => 'Too many tries. Wait 15 minutes.'], 429);
            }
            if (! Hash::check((string) $request->input('password', ''), (string) $user->password)) {
                RateLimiter::hit($key, 900);

                return response()->json(['ok' => false, 'message' => 'That password didn’t work.'], 422);
            }
            RateLimiter::clear($key);
        }

        $until = SettingsUnlock::grant($request);
        $this->log($request, 'Settings unlocked', 'Unlocked locked Settings sections for saving.');

        return response()->json(['ok' => true, 'until' => $until, 'minutes' => SettingsUnlock::minutes()]);
    }

    /** POST /settings/lock — close the window early. */
    public function lock(Request $request)
    {
        SettingsUnlock::lock($request);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Settings locked.');
    }

    /** GET /settings/history */
    public function history(Request $request)
    {
        $section = (string) $request->query('section', '');
        $q = DB::table('settings_changes as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->select('c.*', 'u.name as user_name')
            ->orderByDesc('c.id');
        if ($section !== '') {
            $q->where('c.section', $section);
        }
        $rows = $q->paginate(40)->withQueryString();
        $sections = DB::table('settings_changes')->select('section', 'section_label')->distinct()->orderBy('section_label')->get();

        return view('pages.settings.history', [
            'title' => 'Change history',
            'rows' => $rows,
            'sections' => $sections,
            'section' => $section,
        ]);
    }

    /** POST /settings/history/{id}/undo — puts the old value back (logged as its own change). */
    public function undo(Request $request, int $id)
    {
        $row = DB::table('settings_changes')->where('id', $id)->first();
        abort_unless($row, 404);
        if (! $row->undoable || $row->undone_at || ! $row->model_type || ! $row->attribute) {
            return back()->with('warning', 'That change can’t be undone.');
        }
        if (! class_exists($row->model_type) || ! in_array($row->model_type, SettingsAudit::MODELS, true)) {
            return back()->with('warning', 'That change can’t be undone.');
        }
        $model = $row->model_type::query()->withoutGlobalScopes()->find($row->model_id);
        if (! $model) {
            return back()->with('warning', 'That setting no longer exists.');
        }
        $current = $model->getRawOriginal($row->attribute);
        if (SettingsAudit::decode($current) != SettingsAudit::decode($row->new_value)) {
            return back()->with('warning', 'It has been changed again since. Undo the newer change first.');
        }

        DB::transaction(function () use ($model, $row, $request) {
            if ($row->event === 'created') {
                // It didn't exist before: remove it so the default applies again.
                DB::table($model->getTable())->where($model->getKeyName(), $model->getKey())->delete();
            } else {
                DB::table($model->getTable())->where($model->getKeyName(), $model->getKey())
                    ->update([$row->attribute => $row->old_value, 'updated_at' => now()]);
            }
            DB::table('settings_changes')->insert([
                'user_id' => $request->user()->id,
                'section' => $row->section,
                'section_label' => $row->section_label,
                'event' => 'undo',
                'model_type' => $row->model_type,
                'model_id' => $row->model_id,
                'attribute' => $row->attribute,
                'label' => $row->label,
                'old_value' => $row->new_value,
                'new_value' => $row->old_value,
                'summary' => mb_substr('Undo — '.$row->label.': '.SettingsAudit::describe(SettingsAudit::decode($row->new_value), SettingsAudit::decode($row->old_value)), 0, 490),
                'is_secret' => false,
                'undoable' => false,
                'undo_of_id' => $row->id,
                'ip' => $request->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('settings_changes')->where('id', $row->id)->update(['undone_at' => now(), 'undone_by' => $request->user()->id]);
        });
        \App\Support\Access::forget();
        $this->log($request, 'Settings change undone', $row->summary);

        return back()->with('success', 'Undone. The old value is back and the undo is in the history.');
    }

    protected function log(Request $request, string $action, string $desc): void
    {
        try {
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'organization_id' => $request->user()->organization_id ?? 1,
                'action' => $action,
                'subject_type' => 'settings',
                'subject_id' => null,
                'description' => mb_substr($desc, 0, 490),
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
    }
}
