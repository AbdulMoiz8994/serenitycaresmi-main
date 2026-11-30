<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers which devices a person is signed in on (My account › Where you're signed in).
 * Written at most every 5 minutes per session. The session id is stored encrypted so a
 * device can be signed out from My account.
 */
class TrackUserDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        try {
            $user = $request->user();
            if ($user && $request->hasSession()) {
                $sid = $request->session()->getId();
                $hash = hash('sha256', $sid);
                if (Cache::add('vx-dev:'.$hash, 1, 300)) {
                    $now = now();
                    $row = ['user_id' => $user->id, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'ip' => $request->ip(), 'last_active_at' => $now, 'updated_at' => $now];
                    $n = DB::table('user_devices')->where('session_hash', $hash)->update($row);
                    if (! $n) {
                        DB::table('user_devices')->insertOrIgnore($row + ['session_hash' => $hash, 'session_ref' => Crypt::encryptString($sid), 'created_at' => $now]);
                    }
                }
            }
        } catch (\Throwable) {
        }

        return $response;
    }
}
