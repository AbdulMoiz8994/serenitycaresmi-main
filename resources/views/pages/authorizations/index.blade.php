@extends('layouts.app')

@section('content')
@php
    $icoMail = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M3.5 6.5l8.5 6.5 8.5-6.5"/></svg>';
    $icoFax = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 9V3.5h10V9"/><rect x="3" y="9" width="18" height="9" rx="2"/><path d="M7 15h10v5.5H7z"/></svg>';
    $icoPortal = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M3 9h18M7 6.5h.01M10 6.5h.01"/></svg>';
@endphp
<div class="vx-page va" x-data="authBoard(@js($rows), @js($months))" x-init="init()">

    {{-- Header --}}
    <div class="vx-lhead">
        <div>
            <h1 class="vx-h1">Authorizations</h1>
            <p class="va-sub">{{ $kpis['total'] }} active clients · {{ $kpis['with_auth'] }} with an authorization on file</p>
        </div>
        <div class="vx-acts">
            <a href="{{ route('settings.payer-request-rules') }}" class="va-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/></svg>
                Payer request rules
            </a>
            <button type="button" class="va-btn va-btn-pri" x-on:click="logAuthOpen = true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Log authorization
            </button>
        </div>
    </div>

    {{-- Success / warning messages show as the app's standard toast (layout). --}}

    {{-- Alert cards (the page opens on "Expiring in 30 days") --}}
    <div class="vx-alertbar va-alerts">
        <button type="button" class="vx-al vx-al-exp" :class="bucket === 'exp' && 'is-on'" @click="setBucket(bucket === 'exp' ? 'all' : 'exp')">
            <span class="vx-al-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.3"/></svg></span>
            <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $kpis['exp'] }}</span><span class="vx-al-t">Expired</span></span><span class="vx-al-s">MICH / PA past the end date · request a new one</span></span>
        </button>
        <button type="button" class="vx-al vx-al-soon" :class="bucket === 'reassess' && 'is-on'" @click="setBucket(bucket === 'reassess' ? 'all' : 'reassess')">
            <span class="vx-al-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg></span>
            <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $kpis['reassess'] }}</span><span class="vx-al-t">Reassessment due</span></span><span class="vx-al-s">DHS Home Help · service continues, schedule the review</span></span>
        </button>
        <button type="button" class="vx-al vx-al-soon" :class="bucket === 'd30' && 'is-on'" @click="setBucket(bucket === 'd30' ? 'all' : 'd30')">
            <span class="vx-al-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg></span>
            <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $kpis['d30'] }}</span><span class="vx-al-t">Expiring in 30 days</span></span><span class="vx-al-s">Renew now, before service lapses</span></span>
        </button>
        <button type="button" class="vx-al vx-al-soon" :class="bucket === 'doc_only' && 'is-on'" @click="setBucket(bucket === 'doc_only' ? 'all' : 'doc_only')">
            <span class="vx-al-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/><path d="M9 13l2 2 4-4"/></svg></span>
            <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $kpis['doc_only'] }}</span><span class="vx-al-t">PDF on file — enter auth</span></span><span class="vx-al-s">PA / Time &amp; Task uploaded · open Program &amp; Auth</span></span>
        </button>
        <button type="button" class="vx-al vx-al-mute" :class="bucket === 'none' && 'is-on'" @click="setBucket(bucket === 'none' ? 'all' : 'none')">
            <span class="vx-al-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg></span>
            <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $kpis['none'] }}</span><span class="vx-al-t">No authorization</span></span><span class="vx-al-s">Active client, no PDF and no Care Detail</span></span>
        </button>
    </div>

    {{-- Renewals ahead: authorizations ending each month --}}
    <div class="va-mhead"><h2>Renewals ahead</h2><span>Authorizations ending each month</span></div>
    @php $maxMonth = max(1, collect($months)->max('n')); @endphp
    <div class="va-months">
        @foreach($months as $i => $m)
            <button type="button" class="va-mo {{ $i === 0 ? 'is-now' : '' }}" :class="bucket === 'mo:{{ $m['key'] }}' && 'is-on'" @click="setBucket(bucket === 'mo:{{ $m['key'] }}' ? 'd30' : 'mo:{{ $m['key'] }}')">
                <span class="va-mo-l">{{ $m['label'] }}</span>
                <span class="va-mo-v">{{ $m['n'] }}<small>{{ $m['n'] === 1 ? 'ends' : 'end' }}</small></span>
                <span class="va-mo-b"><i style="width: {{ max(4, round($m['n'] / $maxMonth * 100)) }}%"></i></span>
            </button>
        @endforeach
    </div>

    {{-- Filters --}}
    <div class="vx-filters">
        <label class="vx-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
            <input type="search" x-model="q" @input="page = 1" placeholder="Search client, payer, coordinator…" autocomplete="off">
        </label>
        <select class="va-select" x-model="payer" @change="page = 1" aria-label="Payer">
            <option value="all">All payers</option>
            @foreach($payers as $p)
                <option value="{{ $p['name'] }}">{{ $p['name'] }} ({{ $p['n'] }})</option>
            @endforeach
        </select>
        <div class="vx-seg" role="group" aria-label="Program">
            <span class="vx-seg-l">Program</span>
            <template x-for="p in ['all','DHS','MICH']" :key="p">
                <button type="button" :class="prog === p && 'is-on'" @click="prog = p; page = 1" x-text="p === 'all' ? 'All' : p"></button>
            </template>
        </div>
        <div class="vx-seg" role="group" aria-label="Group by">
            <span class="vx-seg-l">Group</span>
            <button type="button" :class="grp === 'urg' && 'is-on'" @click="grp = 'urg'; page = 1">Urgency</button>
            <button type="button" :class="grp === 'payer' && 'is-on'" @click="grp = 'payer'; page = 1">Payer</button>
        </div>
        <button type="button" class="vx-chipbtn" :class="bucket === 'all' && 'is-on'" @click="setBucket(bucket === 'all' ? 'd30' : 'all')">All authorizations</button>
    </div>

    {{-- Bulk bar: shows the split by each payer's method before staging --}}
    <div class="va-bulk" x-show="selected.length" x-cloak>
        <b><span x-text="selected.length"></span> selected</b>
        <span class="va-bsplit">
            <span x-show="split.email" x-text="split.email + (split.email === 1 ? ' email' : ' emails')"></span>
            <span x-show="split.fax" x-text="split.fax + (split.fax === 1 ? ' fax' : ' faxes')"></span>
            <span x-show="split.portal" x-text="split.portal + (split.portal === 1 ? ' portal to-do' : ' portal to-dos')"></span>
        </span>
        <form method="POST" action="{{ route('authorizations.bulk-request') }}" class="va-inline">
            @csrf
            <template x-for="cid in selected" :key="cid"><input type="hidden" name="client_ids[]" :value="cid"></template>
            <button type="submit" class="va-btn va-btn-amb va-btn-sm">Stage requests</button>
        </form>
        <small>Each follows its payer's rule and stays a draft for review.</small>
        <button type="button" class="va-clear" @click="selected = []">Clear</button>
    </div>

    {{-- List --}}
    <section class="va-card">
        <div class="va-lh"><h2 x-text="title"></h2><span x-text="'· ' + filtered.length + (filtered.length === 1 ? ' client' : ' clients')"></span></div>
        <div class="vx-tablewrap">
            <table class="vx-table va-table">
                <thead>
                    <tr>
                        <th class="va-cbcol"><input type="checkbox" class="va-cb" :checked="allSelected" @change="toggleAll($event.target.checked)" title="Select all in this view"></th>
                        <th>Client</th>
                        <th>Payer &amp; coordinator</th>
                        <th>Authorization</th>
                        <th>Ends</th>
                        <th>Follow-up</th>
                        <th class="va-right">Request</th>
                    </tr>
                </thead>
                <template x-for="g in pageGroups" :key="g.key">
                    <tbody>
                        <tr class="va-grp">
                            <td colspan="7">
                                <i class="va-gdot" :class="'va-b-' + g.tone" x-show="grp === 'urg'"></i>
                                <span x-text="g.label"></span><em x-text="g.total"></em>
                                <span class="va-grule" x-show="grp === 'payer'">
                                    <span class="va-ch" :class="'va-ch-' + g.method" x-text="methodLabel(g.method)"></span>
                                    <span x-text="g.rule"></span>
                                </span>
                            </td>
                        </tr>
                        <template x-for="r in g.rows" :key="r.id">
                            <tr class="vx-row" @click="go(r)">
                                <td class="va-cbcol" @click.stop><input type="checkbox" class="va-cb" :checked="selected.includes(r.client_id)" @change="toggle(r.client_id)" :aria-label="'Select ' + r.name"></td>
                                <td>
                                    <div class="vx-who">
                                        <template x-if="r.photo"><img class="vx-av" :src="r.photo" alt=""></template><template x-if="!r.photo"><span class="vx-av vx-av-i" x-text="r.initials"></span></template>
                                        <div><b x-text="r.name"></b><span><em class="va-prog" :class="r.program === 'MICH' && 'is-mich'" x-text="r.program_display || r.program"></em> <span x-text="r.county || ''"></span></span></div>
                                    </div>
                                </td>
                                <td>
                                    <div class="va-py">
                                        <b x-text="r.payer"></b>
                                        <span x-text="(r.coord || 'No coordinator') + (r.asw ? ' · ASW ' + r.asw : '')"></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="va-an">
                                        <template x-if="r.auth_id">
                                            <div>
                                                <b><span x-text="r.amount"></span><em class="va-flag" x-show="r.flag" x-text="r.flag"></em></b>
                                                <span x-text="(r.period || '') + (r.auth_num ? ' · #' + r.auth_num : '')"></span>
                                            </div>
                                        </template>
                                        <template x-if="!r.auth_id && r.bucket === 'doc_only'"><b class="va-none" style="color:#b54708">PDF uploaded — enter Care Detail</b></template>
                                        <template x-if="!r.auth_id && r.bucket !== 'doc_only'"><b class="va-none">Nothing on file</b></template>
                                    </div>
                                </td>
                                <td>
                                    <div class="va-ends"><b :class="'va-t-' + ({doc_only:'d30',reassess:'d30'}[r.bucket] || r.bucket)" x-text="r.ends_label"></b><span x-text="r.ends_sub"></span></div>
                                </td>
                                <td>
                                    <div class="va-fu">
                                        <b :class="'va-fu-' + r.follow_up.tone" x-text="r.follow_up.label"></b>
                                        <span x-show="r.follow_up.date" x-text="r.follow_up.date"></span>
                                    </div>
                                </td>
                                <td class="va-right" @click.stop>
                                    <div class="va-act" x-data="{ open: false }" @click.outside="open = false">
                                        <a x-show="r.bucket === 'doc_only'" x-cloak class="va-btn va-btn-sm va-btn-pri" :href="'/clients/' + r.client_id + '?tab=authorization'">Enter on chart →</a>
                                        <button type="button" x-show="r.bucket !== 'doc_only'" class="va-btn va-btn-sm" :class="['exp','reassess','d30','none'].includes(r.bucket) ? 'va-btn-pri' : 'va-btn-ghost'" @click="openReq(r)">
                                            <span class="va-mi" x-show="r.method === 'email'">{!! $icoMail !!}</span>
                                            <span class="va-mi" x-show="r.method === 'fax'">{!! $icoFax !!}</span>
                                            <span class="va-mi" x-show="r.method === 'portal'">{!! $icoPortal !!}</span>
                                            <span x-text="r.req_label"></span>
                                        </button>
                                        <button type="button" class="va-kebab" @click="open = !open" aria-label="More actions">
                                            <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5.5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="18.5" r="1.6"/></svg>
                                        </button>
                                        <div class="va-menu" x-show="open" x-cloak>
                                            <button type="button" x-show="r.auth_id" @click="open = false; $dispatch('open-log-response', { clientId: r.client_id, authId: r.auth_id, program: r.program, name: r.name })">Log update</button>
                                            <a :href="'/clients/' + r.client_id + '?tab=authorization'">Open authorization tab</a>
                                            <a href="{{ route('settings.payer-request-rules') }}" x-text="'Request rule for ' + r.payer"></a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </template>
                <tbody x-show="filtered.length === 0">
                    <tr><td colspan="7" class="vx-empty"><b>Nothing here</b><span>No authorizations match this view.</span></td></tr>
                </tbody>
            </table>
        </div>
        <div class="vx-pager">
            <div class="vx-pager-l">
                <span>Showing <b x-text="filtered.length ? (page - 1) * per + 1 : 0"></b>–<b x-text="Math.min(page * per, filtered.length)"></b> of <b x-text="filtered.length"></b></span>
                <label>Rows
                    <select x-model.number="per" @change="page = 1"><option value="25">25</option><option value="50">50</option><option value="100">100</option></select>
                </label>
            </div>
            <div class="vx-pager-r">
                <button type="button" @click="page = Math.max(1, page - 1)" :disabled="page <= 1" aria-label="Previous page">‹</button>
                <span x-text="page + ' / ' + pages"></span>
                <button type="button" @click="page = Math.min(pages, page + 1)" :disabled="page >= pages" aria-label="Next page">›</button>
            </div>
        </div>
    </section>

    {{-- Request drawer: pre-filled from the payer's rule --}}
    <template x-teleport="body">
        <div class="va-drawer-wrap" x-show="req.open" x-cloak @keydown.escape.window="req.open = false">
            <div class="va-scrim" @click="req.open = false"></div>
            <aside class="va-drawer">
                <form method="POST" :action="'{{ url('/authorizations') }}/' + req.clientId + '/stage-request'" class="va-dform">
                    @csrf
                    <input type="hidden" name="method" :value="req.d.method">
                    <div class="va-dh">
                        <div>
                            <h3 x-text="(req.d.has_auth ? 'Renew ' : 'Request ') + (req.d.what || 'authorization')"></h3>
                            <p x-text="req.name + ' · ' + (req.d.payer || '')"></p>
                        </div>
                        <button type="button" class="va-dx" @click="req.open = false" aria-label="Close">×</button>
                    </div>
                    <div class="va-db">
                        <div class="va-loading" x-show="req.loading">Loading…</div>
                        <template x-if="!req.loading && req.error"><div class="va-flash va-flash-warn" x-text="req.error"></div></template>
                        <template x-if="!req.loading && !req.error">
                            <div class="va-dstack">
                                <div class="va-how">
                                    <span class="va-hi" :class="'va-ch-' + req.d.method">
                                        <span x-show="req.d.method === 'email'">{!! $icoMail !!}</span>
                                        <span x-show="req.d.method === 'fax'">{!! $icoFax !!}</span>
                                        <span x-show="req.d.method === 'portal'">{!! $icoPortal !!}</span>
                                    </span>
                                    <div>
                                        <b x-text="req.d.is_default ? 'No request rule set for ' + req.d.payer : req.d.payer + ' takes requests by ' + methodLabel(req.d.method).toLowerCase()"></b>
                                        <span x-text="req.d.is_default ? 'Using the default: email to the case coordinator on the chart.' : (req.d.note || req.d.send_to)"></span>
                                        <a :href="req.d.rules_url">Edit payer request rules →</a>
                                    </div>
                                </div>

                                <template x-if="req.d.method === 'email'">
                                    <div class="va-dstack">
                                        <div class="va-fld"><label>To</label><input name="to" x-model="req.d.to" placeholder="Name <email@example.com>"><small class="va-miss" x-show="req.d.to_missing">No email on file for <span x-text="req.d.to_name"></span>. Type one here, or add it on the chart.</small></div>
                                        <div class="va-fld"><label>CC</label><input name="cc" x-model="req.d.cc" placeholder="Optional"></div>
                                        <div class="va-fld"><label>Subject</label><input name="subject" x-model="req.d.subject"></div>
                                        <div class="va-fld"><label>Message <span x-show="req.d.template" x-text="'· from “' + req.d.template + '”'"></span></label><textarea name="body" x-model="req.d.body" rows="10"></textarea></div>
                                    </div>
                                </template>

                                <template x-if="req.d.method === 'fax'">
                                    <div class="va-dstack">
                                        <div class="va-fld"><label>Fax to</label><input name="fax_to" x-model="req.d.fax_to" placeholder="Fax number"><small class="va-miss" x-show="req.d.fax_missing">No fax number set. Add it in the payer rule or type it here.</small></div>
                                        <div class="va-fld"><label>Pages in this fax</label>
                                            <div class="va-att">
                                                <template x-for="pg in req.d.pages" :key="pg.label">
                                                    <div><span x-text="pg.label"></span><em :class="!pg.ok && 'is-miss'" x-text="pg.ok ? 'Ready' : 'Not on file'"></em></div>
                                                </template>
                                            </div>
                                        </div>
                                        <div class="va-fld"><label>Cover sheet note</label><input name="cover_note" x-model="req.d.cover_note"></div>
                                    </div>
                                </template>

                                <template x-if="req.d.method === 'portal'">
                                    <div class="va-dstack">
                                        <div class="va-att">
                                            <div><span x-text="'1. Open ' + req.d.portal"></span><em>Manual</em></div>
                                            <div><span x-text="'2. Submit the ' + req.d.what + ' request'"></span><em>Manual</em></div>
                                            <div><span>3. Log the portal reference # here</span><em>Manual</em></div>
                                        </div>
                                        <div class="va-fld"><label>Portal reference # (optional now)</label><input name="portal_ref" placeholder="Add it once submitted"></div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                    <div class="va-df">
                        <small x-text="req.d.method === 'portal' ? 'Logs a to-do on the client so it isn’t lost.' : 'Saved as a draft. Nothing sends until ' + (req.d.method === 'fax' ? 'fax' : 'email') + ' delivery is set up.'"></small>
                        <button type="button" class="va-btn" @click="req.open = false">Cancel</button>
                        <button type="submit" class="va-btn va-btn-pri" :disabled="req.loading || !!req.error" x-text="req.d.method === 'portal' ? 'Log to-do' : (req.d.method === 'fax' ? 'Stage fax' : 'Stage email')"></button>
                    </div>
                </form>
            </aside>
        </div>
    </template>

    {{-- Log authorization: pick a client, then open that client's add-authorization form --}}
    <template x-teleport="body">
        <div x-show="logAuthOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4"
             @keydown.escape.window="logAuthOpen = false">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="logAuthOpen = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" @click.stop>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-base font-bold text-[#0f172a]">Log authorization</h3>
                    <button type="button" @click="logAuthOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                </div>
                <p class="text-xs text-[#64748b] mb-4">Authorizations belong to a client. Pick the client and we'll open their add-authorization form.</p>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Client <span class="text-[#ef4444]">*</span></label>
                <select x-model="logAuthClient" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                    <option value="">Select a client…</option>
                    @foreach($clientOptions as $opt)
                        <option value="{{ $opt['id'] }}">{{ $opt['name'] }}</option>
                    @endforeach
                </select>
                <div class="flex items-center justify-end gap-3 pt-5">
                    <button type="button" @click="logAuthOpen = false" class="va-btn">Cancel</button>
                    <button type="button" :disabled="!logAuthClient" class="va-btn va-btn-pri"
                            @click="if (logAuthClient) window.location.href = '{{ url('clients') }}/' + logAuthClient + '?tab=authorization&add_auth=1'">Continue →</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Log authorization update / response (unchanged behaviour) --}}
    <div x-data="{
            open:false, clientId:null, authId:'', program:'', name:'', outcome:'approved',
            base: @js(url('/authorizations')),
            get action(){ return this.base + '/' + this.clientId + '/log-response'; }
         }"
         @open-log-response.window="const d=$event.detail||{}; open=true; clientId=d.clientId; authId=d.authId||''; program=d.program||''; name=d.name||''; outcome='approved';">
        <template x-teleport="body">
            <div x-show="open" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="open=false">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="open=false"></div>
                <div class="relative w-full max-w-lg bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                    <form method="POST" :action="action" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="care_detail_id" :value="authId">
                        <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                            <div>
                                <h3 class="text-base font-bold text-[#0f172a]">Log authorization update</h3>
                                <p class="text-[11px] text-[#94a3b8] mt-0.5"><span x-text="name"></span> · <span x-text="program"></span></p>
                            </div>
                            <button type="button" @click="open=false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                        </div>
                        <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto">
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Outcome</label>
                                <select name="outcome" x-model="outcome" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm outline-none focus:border-[#E569B6]">
                                    <option value="approved">Approved — authorization received</option>
                                    <option value="updated">Updated — hours / dates changed</option>
                                    <option value="denied">Denied</option>
                                    <option value="info">Info only — no change</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-4" x-show="outcome === 'approved' || outcome === 'updated'" x-cloak>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Effective start <span class="normal-case text-[#cbd5e1]">(opt.)</span></label>
                                    <input type="date" name="effective_start" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Effective end</label>
                                    <input type="date" name="effective_end" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4" x-show="outcome === 'approved' || outcome === 'updated'" x-cloak>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Authorized hours <span class="normal-case text-[#cbd5e1]">(hrs/mo)</span></label>
                                    <input type="number" step="0.1" min="0" name="authorized_hours" placeholder="e.g. 155" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Units <span class="normal-case text-[#cbd5e1]">(MICH)</span></label>
                                    <input type="number" step="1" min="0" name="total_units" placeholder="e.g. 620" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Note <span class="normal-case text-[#cbd5e1]">(optional)</span></label>
                                <textarea name="note" rows="2" placeholder="What the coordinator / payer said, reference #, etc." class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Response document <span class="normal-case text-[#cbd5e1]">(optional — filed to the chart)</span></label>
                                <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block w-full text-xs text-[#475569]">
                            </div>
                        </div>
                        <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                            <button type="button" @click="open=false" class="va-btn">Cancel</button>
                            <button type="submit" class="va-btn va-btn-pri">Log update</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    </div>
</div>

@push('scripts')
<script>
function authBoard(rows, months) {
    const GROUPS = {
        docOnly: ['doc_only', 'PDF on file — enter Care Detail on the chart', 'd30'],
        none: ['none', 'No authorization on file', 'mute'],
        reassessOld: ['re2', 'Reassessment overdue more than 30 days', 'd30'],
        reassessNew: ['re1', 'Reassessment due in the last 30 days', 'd30'],
        expOld: ['exp2', 'More than 30 days past the end date', 'exp'],
        expNew: ['exp1', 'Expired in the last 30 days', 'exp'],
        wk1: ['d1', 'This week · ends within 7 days', 'd30'],
        wk2: ['d2', 'Next week · 8–14 days', 'd30'],
        wk3: ['d3', 'Later this month · 15–30 days', 'd30'],
        d60: ['d60', 'Next month · 31–60 days', 'd60'],
        ok: ['ok', 'Current · more than 60 days left', 'ok'],
    };
    const TITLES = {
        exp: 'Expired',
        reassess: 'Reassessment due',
        d30: 'Expiring in 30 days',
        doc_only: 'PDF on file — enter Care Detail',
        none: 'No authorization on file',
        all: 'All authorizations',
    };
    return {
        rows: rows || [], months: months || [],
        bucket: 'd30', prog: 'all', payer: 'all', grp: 'urg', q: '', page: 1, per: 25,
        selected: [], logAuthOpen: false, logAuthClient: '',
        req: { open: false, loading: false, error: '', clientId: null, name: '', d: {} },
        init() {
            const p = new URLSearchParams(window.location.search);
            const v = p.get('view');
            if (v && (['exp', 'reassess', 'd30', 'doc_only', 'none', 'all'].includes(v) || v.startsWith('mo:'))) this.bucket = v;
            if (p.get('payer')) this.payer = p.get('payer');
        },
        setBucket(b) {
            this.bucket = b; this.page = 1;
            const u = new URL(window.location.href);
            if (b === 'd30') u.searchParams.delete('view'); else u.searchParams.set('view', b);
            history.replaceState(null, '', u.toString());
        },
        methodLabel(m) { return m === 'fax' ? 'Fax' : (m === 'portal' ? 'Portal' : 'Email'); },
        get title() {
            if (this.bucket.startsWith('mo:')) { const m = this.months.find(x => 'mo:' + x.key === this.bucket); return m ? m.title : 'Authorizations'; }
            return TITLES[this.bucket] || 'Authorizations';
        },
        inBucket(r) {
            if (this.bucket === 'all') return true;
            if (this.bucket.startsWith('mo:')) return r.days !== null && r.days >= 0 && ('mo:' + r.end_month) === this.bucket;
            return r.bucket === this.bucket;
        },
        get filtered() {
            const q = this.q.trim().toLowerCase();
            const out = this.rows.filter(r => this.inBucket(r)
                && (this.prog === 'all' || r.program === this.prog)
                && (this.payer === 'all' || r.payer === this.payer)
                && (!q || r.search.includes(q)));
            const dk = r => r.bucket === 'doc_only' ? -200000 : (r.bucket === 'reassess' ? -50000 + (r.days ?? 0) : (r.days === null ? -100000 : r.days));
            return this.grp === 'payer'
                ? out.sort((a, b) => a.payer.localeCompare(b.payer) || dk(a) - dk(b))
                : out.sort((a, b) => dk(a) - dk(b));
        },
        groupOf(r) {
            if (this.grp === 'payer') return ['p:' + r.payer, r.payer, 'ok'];
            if (r.bucket === 'doc_only') return GROUPS.docOnly;
            if (r.bucket === 'none') return GROUPS.none;
            if (r.bucket === 'reassess') return r.days < -30 ? GROUPS.reassessOld : GROUPS.reassessNew;
            if (r.bucket === 'exp') return r.days < -30 ? GROUPS.expOld : GROUPS.expNew;
            if (r.bucket === 'd30') return r.days <= 7 ? GROUPS.wk1 : (r.days <= 14 ? GROUPS.wk2 : GROUPS.wk3);
            if (r.bucket === 'd60') return GROUPS.d60;
            return GROUPS.ok;
        },
        get pages() { return Math.max(1, Math.ceil(this.filtered.length / this.per)); },
        get pageGroups() {
            const f = this.filtered;
            const page = Math.min(this.page, this.pages);
            const totals = {};
            f.forEach(r => { const k = this.groupOf(r)[0]; totals[k] = (totals[k] || 0) + 1; });
            const slice = f.slice((page - 1) * this.per, page * this.per);
            const groups = [];
            slice.forEach(r => {
                const [key, label, tone] = this.groupOf(r);
                let g = groups[groups.length - 1];
                if (!g || g.key !== key) { g = { key, label, tone, total: totals[key], rows: [], method: r.method, rule: r.rule_label }; groups.push(g); }
                g.rows.push(r);
            });
            return groups;
        },
        get allSelected() { const f = this.filtered; return f.length > 0 && f.every(r => this.selected.includes(r.client_id)); },
        toggleAll(on) {
            const ids = this.filtered.map(r => r.client_id);
            this.selected = on ? Array.from(new Set([...this.selected, ...ids])) : this.selected.filter(id => !ids.includes(id));
        },
        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
        get split() {
            const s = { email: 0, fax: 0, portal: 0 };
            this.rows.forEach(r => { if (this.selected.includes(r.client_id)) s[r.method] = (s[r.method] || 0) + 1; });
            return s;
        },
        go(r) { window.location = '/clients/' + r.client_id + '?tab=authorization'; },
        async openReq(r) {
            this.req = { open: true, loading: true, error: '', clientId: r.client_id, name: r.name, d: { method: r.method, payer: r.payer, what: r.what, has_auth: !!r.auth_id } };
            try {
                const res = await fetch('{{ url('/authorizations') }}/' + r.client_id + '/request-preview', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (!res.ok) throw new Error('Could not load the request (' + res.status + ').');
                this.req.d = await res.json();
            } catch (e) {
                this.req.error = e.message || 'Could not load the request.';
            }
            this.req.loading = false;
        },
    };
}
</script>
@endpush
@endsection
