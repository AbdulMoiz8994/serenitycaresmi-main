<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * One central check for every signed-in web page (Sep 29 2026).
 * Maps the first URL segment to the permission(s) that open it, so a page
 * can't be reached by typing its address when the person's checkboxes say no.
 * Super admin passes. Also signs out deactivated people and expired access.
 */
class AreaAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->isMethod('GET')) {
            $this->logRecordView($request, $user);
        }
        if (! $user || $user->isSuperAdmin()) {
            return $next($request);
        }

        if (! $user->is_active || ($user->access_expires_at && $user->access_expires_at->isPast())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('signin')->with('error', 'Your access has ended. Contact the office.');
        }

        $path = trim($request->path(), '/');
        $seg = explode('/', $path)[0];

        if (in_array($seg, config('staff_access.demo_segments', []), true)) {
            abort(404);
        }

        foreach (config('staff_access.patterns', []) as $re => $slugs) {
            if (preg_match($re, $path)) {
                return $this->gate($request, $next, $user, $slugs);
            }
        }

        if (isset(config('staff_access.exceptions', [])[$path]) && $request->isMethod('GET')) {
            // e.g. /billing-claims-audit: people without dollar amounts get the status-only page.
            if (! $user->hasPermission('view_billing_amounts') && $user->hasPermission('view_invoice_status') && $path === 'billing-claims-audit') {
                return app(\App\Http\Controllers\BillingStatusController::class)->index($request);
            }
        }

        $need = config('staff_access.areas', [])[$seg] ?? null;
        $res = $need === null ? $next($request) : $this->gate($request, $next, $user, $need);

        return $this->maskMoney($seg, $user, $res);
    }

    /**
     * Last line of defence for "no dollar amounts": on shared pages (dashboard, client
     * charts, queues, reports…) any "$1,234.56" / "$1.2M" left in the HTML or JSON is
     * replaced before it leaves the server. Caregiver pages are skipped (pay stubs are
     * their own permission).
     */
    protected function maskMoney(string $seg, $user, Response $res): Response
    {
        if (! in_array($seg, config('staff_access.mask_money_on', []), true) || $user->hasPermission('view_billing_amounts')) {
            return $res;
        }
        if ($res instanceof \Symfony\Component\HttpFoundation\StreamedResponse || $res instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return $res;
        }
        $type = (string) $res->headers->get('Content-Type', 'text/html');
        if (! str_contains($type, 'html') && ! str_contains($type, 'json')) {
            return $res;
        }
        $body = $res->getContent();
        if (is_string($body) && $body !== '') {
            $res->setContent(preg_replace('/\\$\s?\d[\d,]*(?:\.\d+)?(?:[KkMm]\b)?/u', '$•••', $body));
        }

        return $res;
    }

    /**
     * "Who opened what" (Sep 30 2026): opening a client or caregiver record is logged
     * with the person's name — at most once per record per person every 10 minutes.
     */
    protected function logRecordView(Request $request, $user): void
    {
        if (! preg_match('#^(clients|caregivers|employees)/(\d+)(?:/|$)#', trim($request->path(), '/'), $m)) {
            return;
        }
        if (! \Illuminate\Support\Facades\Cache::add('phi-view:'.$user->id.':'.$m[1].':'.$m[2], 1, 600)) {
            return;
        }
        $isClient = $m[1] === 'clients';
        try {
            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'organization_id' => $user->organization_id ?? 1,
                'action' => 'Record viewed',
                'subject_type' => $isClient ? \App\Models\Client::class : \App\Models\Employee::class,
                'subject_id' => (int) $m[2],
                'description' => 'Opened '.($isClient ? 'client' : 'caregiver').' record #'.$m[2],
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
    }

    protected function gate(Request $request, Closure $next, $user, array $slugs): Response
    {
        foreach ($slugs as $s) {
            if ($user->hasPermission($s)) {
                return $next($request);
            }
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'You don’t have access to this.'], 403);
        }
        abort(403, 'You don’t have access to this page. Ask the owner to update your permissions.');
    }
}
