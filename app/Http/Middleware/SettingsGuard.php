<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Support\SettingsAudit;
use App\Support\SettingsMenu;
use App\Support\SettingsUnlock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

/**
 * Save guard for Settings (Sep 30 2026). Runs on every signed-in web request;
 * it only acts on routes that belong to a Settings section (config/settings_menu.php).
 *
 *  - Settings (all sections) are for the Owner and the platform super admin.
 *  - Saving a locked section needs a fresh authenticator code (SettingsUnlock).
 *  - Stale-edit check: if someone else saved the same section after this page
 *    was opened (_opened_at), the save is stopped instead of overwriting them.
 *  - Every change is recorded (SettingsAudit) and, for money / connections /
 *    security sections, the Owner is emailed when someone else made it.
 */
class SettingsGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $item = SettingsMenu::sectionFor($request);
        if (! $item) {
            return $next($request);
        }
        SettingsAudit::begin($item);

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        $writing = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $isTest = $request->route()?->getName() === 'settings.global.integrations.test';

        // Staff-tab routes keep their own finer rules (StaffAccessController); everything
        // else in Settings is Owner / super admin only, reading included.
        if (empty($item['link']) && ! SettingsMenu::canManage($user)) {
            return $this->deny($request, 'Settings are only open to the Owner.');
        }

        if (! $writing || $isTest) {
            return $next($request);
        }

        if (! empty($item['lock'])) {
            if (! SettingsMenu::isOwner($user)) {
                return $this->deny($request, 'Only the Owner can change '.$item['label'].'.');
            }
            if (! SettingsUnlock::isUnlocked($request)) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Enter your authenticator code to save.', 'needs_code' => true], 423);
                }

                return back()->withInput($request->except(['password', 'current_password', 'credentials']))
                    ->with('warning', 'Enter your authenticator code to save '.$item['label'].'. Nothing was changed.');
            }
        }

        $opened = (int) $request->input('_opened_at', 0);
        if ($opened > 0) {
            $clash = DB::table('settings_changes')
                ->where('section', $item['key'])
                ->where('created_at', '>', date('Y-m-d H:i:s', $opened))
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
                ->orderByDesc('id')->first();
            if ($clash) {
                $who = DB::table('users')->where('id', $clash->user_id)->value('name') ?? 'Someone';

                return back()->withInput($request->except(['password', 'current_password', 'credentials']))
                    ->with('warning', $who.' changed '.$item['label'].' at '.\Illuminate\Support\Carbon::parse($clash->created_at)->format('g:i a').', after you opened this page. Nothing was saved — reload to see their change, then make yours again.');
            }
        }

        $response = $next($request);

        if (! empty($item['lock'])) {
            SettingsUnlock::afterSave($request);
        }
        if (SettingsAudit::$recorded > 0) {
            $this->afterChange($request, $item);
        }

        return $response;
    }

    protected function deny(Request $request, string $msg): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg], 403);
        }
        abort(403, $msg);
    }

    protected function afterChange(Request $request, array $item): void
    {
        $user = $request->user();
        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'organization_id' => $user->organization_id ?? 1,
                'action' => 'Settings changed',
                'subject_type' => 'settings',
                'subject_id' => null,
                'description' => $item['label'].': '.SettingsAudit::$recorded.' change(s). See Settings › Change history.',
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }

        if (empty($item['notify'])) {
            return;
        }
        try {
            $rows = DB::table('settings_changes')->where('user_id', $user->id)->where('section', $item['key'])
                ->orderByDesc('id')->limit(min(20, SettingsAudit::$recorded))->pluck('summary')->reverse()->all();
            $owners = \App\Models\User::query()->where('is_active', true)->where('role', 'Administrator')
                ->where('id', '!=', $user->id)->pluck('email')->filter()->all();
            if (! $owners) {
                return;
            }
            $body = $user->name.' changed '.$item['label'].' on '.now()->format('M j, Y g:i a').":\n\n- ".implode("\n- ", $rows)
                ."\n\nReview or undo it in Valora: Settings › Change history.\nIf this wasn't expected, sign in and check Staff › their account.";
            Mail::raw($body, function ($m) use ($owners, $item) {
                $m->to($owners)->subject('Valora: '.$item['label'].' was changed');
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
