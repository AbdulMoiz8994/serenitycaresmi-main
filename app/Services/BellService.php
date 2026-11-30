<?php

namespace App\Services;

use App\Models\User;
use App\Support\SettingsMenu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The header bell (Sep 30 2026). Real items only, each filtered by what the person may see:
 *  - Approvals: Workflow Queue items the person can approve.
 *  - Messages: their own message notices.
 *  - System (Owner): connection failures, paused agents, settings changed by someone else, go-live checks.
 */
class BellService
{
    public const CATS = ['Approvals', 'Messages', 'System'];

    public const KEY_RE = '/^(wq|cn|ih|ag|sc|gl):[A-Za-z0-9:_\-.]{1,140}$/';

    public function prefs(User $u): array
    {
        $saved = is_array($u->notification_prefs) ? $u->notification_prefs : (json_decode((string) $u->notification_prefs, true) ?: []);

        return array_merge(['approvals' => true, 'messages' => true, 'system' => true, 'email_settings' => true], array_map('boolval', $saved));
    }

    /** @return array<int, array{key:string, cat:string, title:string, sub:string, url:string, at:?string, read:bool, urgent:bool}> */
    public function items(User $u): array
    {
        $p = $this->prefs($u);
        $items = [];

        if ($p['approvals'] && ($u->isSuperAdmin() || $u->hasPermission('approve_queue_items'))) {
            try {
                $org = $u->organization_id;
                $cards = Cache::remember('bell.cards.'.($org ?? 'all'), 60, fn () => app(WorkflowQueueService::class)->approvalCards($org, now()));
                foreach (array_slice($cards, 0, 15) as $c) {
                    $items[] = [
                        'key' => 'wq:'.substr(preg_replace('/[^A-Za-z0-9_\-.]/', '', (string) ($c['slug'] ?? '')), 0, 120),
                        'cat' => 'Approvals',
                        'title' => (string) ($c['title'] ?? 'Approval waiting'),
                        'sub' => trim(($c['kind'] ?? '').(! empty($c['sla']['label']) ? ' · '.$c['sla']['label'] : ''), ' ·'),
                        'url' => $this->rel($c['review_url'] ?? null, '/workflow-queues'),
                        'at' => null,
                        'urgent' => ! empty($c['urgent']),
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($p['messages']) {
            $rows = DB::table('communication_notifications')->where('user_id', $u->id)
                ->where('created_at', '>=', now()->subDays(60))->orderByDesc('id')->limit(15)->get();
            $inbox = $u->isSuperAdmin() || $u->hasPermission('view_communications') ? '/communications/inbox' : '/notifications';
            foreach ($rows as $r) {
                $items[] = ['key' => 'cn:'.$r->id, 'cat' => 'Messages', 'title' => (string) $r->title, 'sub' => (string) $r->body,
                    'url' => $inbox, 'at' => (string) $r->created_at, 'urgent' => false, '_read' => $r->read_at !== null];
            }
        }

        if ($p['system'] && SettingsMenu::isOwner($u)) {
            try {
                foreach (DB::table('global_integration_health')->whereIn('status', ['failed', 'error', 'down', 'fail'])->get() as $h) {
                    $items[] = ['key' => 'ih:'.$h->slug.':'.strtotime((string) $h->last_tested_at), 'cat' => 'System', 'title' => 'Connection failed: '.\Illuminate\Support\Str::headline((string) $h->slug),
                        'sub' => (string) ($h->message ?: 'Test it in Settings › Integrations'), 'url' => route('settings.global', ['tab' => 'integrations'], false), 'at' => (string) $h->last_tested_at, 'urgent' => true];
                }
                foreach (DB::table('ai_agents')->where('is_paused', 1)->get(['id', 'name', 'updated_at']) as $a) {
                    $items[] = ['key' => 'ag:'.$a->id.':'.strtotime((string) $a->updated_at), 'cat' => 'System', 'title' => 'Agent paused: '.$a->name,
                        'sub' => 'Resume it on Staff & AI Agents', 'url' => route('staff.index', ['tab' => 'agents'], false), 'at' => (string) $a->updated_at, 'urgent' => false];
                }
                $changes = DB::table('settings_changes as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                    ->where(fn ($q) => $q->whereNull('c.user_id')->orWhere('c.user_id', '!=', $u->id))
                    ->where('c.created_at', '>=', now()->subDays(14))
                    ->orderByDesc('c.id')->limit(10)->get(['c.id', 'c.section_label', 'c.summary', 'c.created_at', 'u.name']);
                foreach ($changes as $c) {
                    $items[] = ['key' => 'sc:'.$c->id, 'cat' => 'System', 'title' => 'Setting changed: '.($c->section_label ?: 'Settings'),
                        'sub' => \Illuminate\Support\Str::limit(($c->name ?? 'System').' · '.$c->summary, 140), 'url' => route('settings.history', [], false), 'at' => (string) $c->created_at, 'urgent' => false];
                }
                $failing = \App\Support\GoLiveChecks::failing();
                if ($failing > 0) {
                    $items[] = ['key' => 'gl:'.now()->format('Y-m-d').':'.$failing, 'cat' => 'System', 'title' => $failing.' go-live '.($failing === 1 ? 'check needs' : 'checks need').' fixing',
                        'sub' => 'Settings › Security', 'url' => route('settings.global', ['tab' => 'security-compliance'], false), 'at' => now()->startOfDay()->toDateTimeString(), 'urgent' => false];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $read = DB::table('bell_reads')->where('user_id', $u->id)->pluck('item_key')->flip();
        foreach ($items as &$it) {
            $it['read'] = ($it['_read'] ?? false) || isset($read[$it['key']]);
            unset($it['_read']);
        }
        unset($it);

        usort($items, function ($a, $b) {
            if ($a['read'] !== $b['read']) {
                return $a['read'] ? 1 : -1;
            }

            return strcmp((string) ($b['at'] ?? '9999'), (string) ($a['at'] ?? '9999'));
        });

        return $items;
    }

    public function unreadCount(User $u): int
    {
        return Cache::remember('bell.count.'.$u->id, 60, fn () => count(array_filter($this->items($u), fn ($i) => ! $i['read'])));
    }

    public function forget(User $u): void
    {
        Cache::forget('bell.count.'.$u->id);
    }

    public function markRead(User $u, string $key): bool
    {
        if (! preg_match(self::KEY_RE, $key)) {
            return false;
        }
        if (str_starts_with($key, 'cn:')) {
            DB::table('communication_notifications')->where('id', (int) substr($key, 3))->where('user_id', $u->id)->whereNull('read_at')->update(['read_at' => now()]);
        }
        DB::table('bell_reads')->insertOrIgnore(['user_id' => $u->id, 'item_key' => $key, 'read_at' => now()]);
        $this->forget($u);

        return true;
    }

    public function markAll(User $u): int
    {
        $n = 0;
        foreach ($this->items($u) as $i) {
            if (! $i['read'] && $this->markRead($u, $i['key'])) {
                $n++;
            }
        }
        $this->forget($u);

        return $n;
    }

    protected function rel(?string $url, string $fallback): string
    {
        if (! $url) {
            return $fallback;
        }
        $p = parse_url($url);
        $path = $p['path'] ?? '';
        // Some cards were built with the host twice in CLI contexts — keep only the app path.
        if (preg_match('#^/[^/]+\.[a-z]{2,}(/.*)$#i', $path, $m)) {
            $path = $m[1];
        }
        if ($path === '' || $path[0] !== '/') {
            return $fallback;
        }

        return $path.(isset($p['query']) ? '?'.$p['query'] : '');
    }
}
