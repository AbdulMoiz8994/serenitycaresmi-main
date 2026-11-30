<?php

namespace App\Services;

use App\Models\User;
use App\Support\SettingsMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Header search (Sep 30 2026). One search for every page.
 * Results follow the person's permission boxes. Never matches SSN, Medicaid ID or member ID,
 * and never returns dollar amounts.
 */
class QuickSearchService
{
    public const PER_GROUP = 6;

    /** @return array<int, array{label:string, items:array<int, array{label:string, sub:string, url:string}>}> */
    public function search(User $u, string $q): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $q));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $q = mb_substr($q, 0, 60);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $digits = preg_replace('/\D/', '', $q);
        $phoneLike = strlen($digits) >= 4 ? '%'.$digits.'%' : null;
        $can = fn (string $slug) => $u->isSuperAdmin() || $u->hasPermission($slug);
        $groups = [];

        if ($can('view_clients')) {
            $rows = \App\Models\Client::query()
                ->where(function ($w) use ($like, $phoneLike) {
                    $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                        ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])
                        ->orWhere('email', 'like', $like);
                    if ($phoneLike) {
                        $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone,'(',''),')',''),'-',''),' ','') LIKE ?", [$phoneLike]);
                    }
                })
                ->orderBy('last_name')->limit(self::PER_GROUP)->get(['id', 'first_name', 'last_name', 'status', 'mco_name']);
            $groups[] = ['label' => 'Clients', 'items' => $rows->map(fn ($c) => [
                'label' => trim($c->first_name.' '.$c->last_name),
                'sub' => trim(($c->status ?: 'Client').($c->mco_name ? ' · '.$c->mco_name : ' · DHS'), ' ·'),
                'url' => '/clients/'.$c->id,
            ])->all()];
        }

        if ($can('view_caregivers')) {
            $rows = \App\Models\Employee::query()
                ->where(function ($w) use ($like, $phoneLike) {
                    $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                        ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])
                        ->orWhere('email', 'like', $like);
                    if ($phoneLike) {
                        $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone,'(',''),')',''),'-',''),' ','') LIKE ?", [$phoneLike]);
                    }
                })
                ->orderBy('last_name')->limit(self::PER_GROUP)->get(['id', 'first_name', 'last_name', 'status']);
            $groups[] = ['label' => 'Caregivers', 'items' => $rows->map(fn ($e) => [
                'label' => trim($e->first_name.' '.$e->last_name),
                'sub' => 'Caregiver'.($e->status ? ' · '.$e->status : ''),
                'url' => '/caregivers/'.$e->id,
            ])->all()];
        }

        if ($can('view_staff')) {
            $rows = User::query()->where('is_active', true)->whereIn('role', \App\Support\Access::officeRoles())
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orderBy('name')->limit(self::PER_GROUP)->get(['id', 'name', 'role']);
            $groups[] = ['label' => 'Staff', 'items' => $rows->map(fn ($s) => [
                'label' => $s->name,
                'sub' => \App\Support\Access::typeForRole($s->role)['label'] ?? $s->role,
                'url' => '/staff/'.$s->id,
            ])->all()];
        }

        if ($can('view_directory')) {
            $rows = \App\Models\Contact::query()
                ->where(function ($w) use ($like, $phoneLike) {
                    $w->where('name', 'like', $like)->orWhere('clinic_name', 'like', $like)->orWhere('email', 'like', $like);
                    if ($phoneLike) {
                        $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone,'(',''),')',''),'-',''),' ','') LIKE ?", [$phoneLike]);
                    }
                })
                ->orderBy('name')->limit(self::PER_GROUP)->get(['id', 'name', 'type', 'clinic_name']);
            $groups[] = ['label' => 'Directory', 'items' => $rows->map(fn ($c) => [
                'label' => $c->name,
                'sub' => trim(Str::headline((string) $c->type).($c->clinic_name ? ' · '.$c->clinic_name : ''), ' ·'),
                'url' => '/directory/'.$c->id,
            ])->all()];
        }

        if ($can('view_invoice_status') && preg_match('/[A-Za-z]*-?\d{3,}/', $q)) {
            $money = $can('view_billing_amounts');
            $rows = \App\Models\BillingClaimAudit::query()
                ->where(fn ($w) => $w->where('invoice_number', 'like', $like)->orWhere('claim_number', 'like', $like))
                ->orderByDesc('id')->limit(self::PER_GROUP)
                ->get(['id', 'client_id', 'invoice_number', 'claim_number', 'billing_period', 'paid_at', 'submitted_at', 'claim_status', 'payment_status']);
            $names = \App\Models\Client::query()->whereIn('id', $rows->pluck('client_id')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');
            $groups[] = ['label' => 'Invoices', 'items' => $rows->map(function ($b) use ($names, $money) {
                $st = $b->paid_at || $b->payment_status === 'paid' ? 'Paid'
                    : (in_array(strtolower((string) $b->claim_status), ['rejected', 'denied'], true) ? 'Rejected'
                    : ($b->submitted_at ? 'Awaiting payment' : 'Not submitted'));
                $c = $names[$b->client_id] ?? null;

                return [
                    'label' => ($b->invoice_number ?: $b->claim_number ?: 'Invoice #'.$b->id).($c ? ' · '.$c->first_name.' '.$c->last_name : ''),
                    'sub' => $st.($b->billing_period ? ' · '.$b->billing_period : ''),
                    'url' => $money ? '/billing-claims-audit/'.$b->id : '/billing-claims-audit?q='.urlencode((string) ($b->invoice_number ?: $b->claim_number)),
                ];
            })->all()];
        }

        // Pages the person can open
        $pages = [];
        try {
            foreach (\App\Helpers\MenuHelper::getMenuGroups() as $g) {
                foreach ($g['items'] ?? [] as $it) {
                    if (! empty($it['path']) && str_contains(mb_strtolower($it['name'] ?? ''), mb_strtolower($q))) {
                        $pages[] = ['label' => $it['name'], 'sub' => 'Page', 'url' => $it['path']];
                    }
                }
            }
        } catch (\Throwable) {
        }
        foreach ([['My account', '/profile', 'account password authenticator profile devices'], ['Notifications', '/notifications', 'notifications bell alerts']] as [$l, $url, $kw]) {
            if (str_contains(mb_strtolower($l.' '.$kw), mb_strtolower($q))) {
                $pages[] = ['label' => $l, 'sub' => 'Page', 'url' => $url];
            }
        }
        $groups[] = ['label' => 'Pages', 'items' => array_slice($pages, 0, self::PER_GROUP)];

        if (SettingsMenu::canManage($u)) {
            $ql = mb_strtolower($q);
            $hits = array_values(array_filter(SettingsMenu::searchEntries(), fn ($e) => str_contains(mb_strtolower($e['label'].' '.$e['keywords']), $ql)));
            $groups[] = ['label' => 'Settings', 'items' => array_map(fn ($e) => ['label' => $e['label'], 'sub' => $e['sub'], 'url' => $this->path($e['url'])], array_slice($hits, 0, self::PER_GROUP))];
        }

        return array_values(array_filter($groups, fn ($g) => ! empty($g['items'])));
    }

    protected function path(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
    }
}
