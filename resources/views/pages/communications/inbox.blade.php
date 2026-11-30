@extends('layouts.app')

@section('content')
<div class="bt-mail" x-data="inbox()">

    {{-- Rail --}}
    <aside class="bt-rail">
        <button type="button" class="bt-compose" @click="openCompose()">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
            <span>Compose</span>
        </button>

        <nav class="bt-folders">
            <template x-for="f in folders" :key="f.key">
                <button type="button" @click="folder = f.key"
                    :class="folder === f.key ? 'bt-fold bt-fold-on' : 'bt-fold'">
                    <span class="bt-fold-ic" x-html="f.icon"></span>
                    <span class="bt-fold-label" x-text="f.label"></span>
                    <span class="bt-fold-count" x-show="f.count > 0" x-text="f.count"></span>
                </button>
            </template>
        </nav>

        <div class="bt-rail-foot">
            Email only · in &amp; out, threaded by conversation.
            <a href="{{ route('communications.index') }}" class="bt-rail-link">Open full activity log →</a>
        </div>
    </aside>

    {{-- List column --}}
    <section class="bt-list">
        <div class="bt-list-top">
            <div class="bt-search">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="text" x-model="q" placeholder="Search mail">
            </div>
            <div class="bt-list-title">
                <span x-text="currentFolderLabel()"></span>
                <span class="bt-list-sub" x-text="visible().length + ' conversation' + (visible().length === 1 ? '' : 's')"></span>
            </div>
        </div>

        <div class="bt-scroll">
            <template x-for="t in visible()" :key="t.id">
                <div :class="current && current.id === t.id ? 'bt-row bt-row-on' : 'bt-row'" @click="select(t)">
                    <button type="button" class="bt-star" @click.stop="toggleStar(t)" :class="isStarred(t) ? 'is-on' : ''" title="Star">
                        <svg viewBox="0 0 24 24" width="16" height="16" :fill="isStarred(t) ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                    </button>
                    <span class="bt-ava" x-text="t.initials"></span>
                    <div class="bt-row-body">
                        <div class="bt-row-line">
                            <span class="bt-row-party" :class="t.unread ? 'is-unread' : ''" x-text="t.party"></span>
                            <span class="bt-row-when" x-text="t.when"></span>
                        </div>
                        <div class="bt-row-subj" :class="t.unread ? 'is-unread' : ''">
                            <span x-text="t.subject"></span>
                            <span class="bt-row-count" x-show="t.count > 1" x-text="t.count"></span>
                        </div>
                        <div class="bt-row-prev" x-text="t.preview"></div>
                    </div>
                    <span class="bt-row-dot" x-show="t.unread"></span>
                </div>
            </template>
            <div class="bt-empty" x-show="visible().length === 0" x-cloak>
                <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="m4 7 8 6 8-6"/></svg>
                <div x-text="'Nothing in ' + currentFolderLabel()"></div>
            </div>
        </div>
    </section>

    {{-- Reading pane --}}
    <section class="bt-read">
        <template x-if="!current">
            <div class="bt-none">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="m4 7 8 6 8-6"/></svg>
                <div>Select a conversation to read it here</div>
            </div>
        </template>
        <template x-if="current">
            <div class="bt-thread">
                <div class="bt-thead">
                    <div class="bt-tsubj" x-text="current.subject"></div>
                    <div class="bt-tmeta">
                        <span class="bt-ava sm" x-text="current.initials"></span>
                        <span class="bt-tparty" x-text="current.party"></span>
                        <span class="bt-temail" x-show="current.party_email" x-text="'<' + current.party_email + '>'"></span>
                        <span class="bt-tcount" x-text="'· ' + current.count + (current.count > 1 ? ' messages' : ' message')"></span>
                    </div>
                </div>

                <div class="bt-msgs">
                    <template x-for="(m, i) in current.messages" :key="i">
                        <div :class="isInbound(m) ? 'bt-bubble in' : 'bt-bubble out'">
                            <div class="bt-bhead">
                                <span class="bt-bfrom" x-text="isInbound(m) ? ('From: ' + current.party) : 'From: Serenity Cares'"></span>
                                <span class="bt-bwhen" x-text="m.when"></span>
                            </div>
                            <div class="bt-bbody" x-text="m.body"></div>
                            <div class="bt-bfoot">
                                <span class="bt-pill" x-text="isInbound(m) ? 'Received' : ('Sent · ' + m.status)"></span>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="bt-reply">
                    <form method="POST" x-bind:action="replyUrl()">
                        @csrf
                        <div class="bt-reply-head">
                            <span class="bt-reply-to">Reply to <strong x-text="current.party"></strong></span>
                            <label class="bt-sig-toggle">
                                <input type="checkbox" x-model="sigOn" @change="applySig()"> Signature
                            </label>
                        </div>
                        <textarea name="body" x-model="replyBody" required rows="5" placeholder="Type your reply…"></textarea>
                        <div class="bt-reply-actions">
                            <span class="bt-reply-note">Logs an outgoing email against this conversation.</span>
                            <button type="submit" class="bt-send">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                Send
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    </section>

    {{-- Compose modal --}}
    <div class="bt-compose-overlay" x-show="composeOpen" x-cloak @click.self="composeOpen = false">
        <div class="bt-compose-win">
            <div class="bt-compose-bar">
                <span>New message</span>
                <button type="button" class="bt-compose-x" @click="composeOpen = false">&times;</button>
            </div>
            <form method="POST" action="{{ url('communications/inbox/compose') }}">
                @csrf
                <div class="bt-compose-field">
                    <label>To</label>
                    <input type="text" name="to" x-model="composeTo" required placeholder="recipient@email.com">
                </div>
                <div class="bt-compose-field">
                    <label>Subject</label>
                    <input type="text" name="subject" x-model="composeSubject" placeholder="Subject">
                </div>
                <textarea name="body" x-model="composeBody" required rows="10" placeholder="Write your email…"></textarea>
                <div class="bt-compose-foot">
                    <button type="submit" class="bt-send">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                        Send
                    </button>
                    <label class="bt-sig-toggle">
                        <input type="checkbox" x-model="sigOnCompose" @change="applySigCompose()"> Signature
                    </label>
                </div>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="bt-toast" x-data="{show:true}" x-show="show" x-init="setTimeout(()=>show=false,4000)" x-cloak>{{ session('success') }}</div>
    @endif
</div>

<style>
    [x-cloak]{ display:none !important; }
    .bt-mail{ display:grid; grid-template-columns: 210px 360px 1fr; gap:16px; align-items:start; }
    @media (max-width:1100px){ .bt-mail{ grid-template-columns:1fr; } }

    /* Rail */
    .bt-rail{ background:#fff; border:1px solid #DCEAE5; border-radius:16px; padding:12px; position:sticky; top:12px; }
    .bt-compose{ display:flex; align-items:center; gap:10px; width:100%; justify-content:center; padding:12px 16px; font-size:14px; font-weight:700; color:#fff; background:#E569B6; border:none; border-radius:14px; cursor:pointer; box-shadow:0 2px 8px rgba(229,105,182,.25); transition:background .15s; }
    .bt-compose:hover{ background:#C94A9A; }
    .bt-folders{ margin-top:12px; display:flex; flex-direction:column; gap:2px; }
    .bt-fold{ display:flex; align-items:center; gap:12px; width:100%; padding:9px 12px; border:none; background:transparent; border-radius:0 999px 999px 0; margin-left:-12px; padding-left:20px; font-size:13.5px; font-weight:600; color:#475569; cursor:pointer; transition:background .12s; text-align:left; }
    .bt-fold:hover{ background:#EEF4F2; }
    .bt-fold-on{ background:#F8F9FB; color:#C94A9A; font-weight:800; }
    .bt-fold-ic{ display:flex; width:18px; height:18px; color:currentColor; }
    .bt-fold-ic svg{ width:18px; height:18px; }
    .bt-fold-label{ flex:1; }
    .bt-fold-count{ font-size:11px; font-weight:700; color:#64748b; }
    .bt-fold-on .bt-fold-count{ color:#C94A9A; }
    .bt-rail-foot{ margin-top:14px; padding-top:12px; border-top:1px solid #EEF4F2; font-size:11px; color:#94a3b8; line-height:1.6; }
    .bt-rail-link{ display:block; margin-top:8px; color:#E569B6; font-weight:600; }

    /* List */
    .bt-list{ background:#fff; border:1px solid #DCEAE5; border-radius:16px; overflow:hidden; display:flex; flex-direction:column; max-height:calc(100vh - 130px); }
    .bt-list-top{ border-bottom:1px solid #EEF4F2; }
    .bt-search{ display:flex; align-items:center; gap:8px; padding:12px 16px; color:#94a3b8; }
    .bt-search input{ flex:1; border:none; outline:none; font-size:13px; color:#334155; background:transparent; }
    .bt-list-title{ display:flex; align-items:baseline; gap:8px; padding:2px 16px 10px; font-size:13px; font-weight:800; color:#0f172a; }
    .bt-list-sub{ font-size:11px; font-weight:600; color:#94a3b8; }
    .bt-scroll{ overflow-y:auto; }
    .bt-row{ display:flex; gap:10px; align-items:flex-start; padding:11px 14px; border-bottom:1px solid #EEF4F2; cursor:pointer; transition:background .12s; }
    .bt-row:hover{ background:#EEF4F2; }
    .bt-row-on{ background:#F8F9FB; }
    .bt-row-on:hover{ background:#F8F9FB; }
    .bt-star{ border:none; background:transparent; padding:2px; margin-top:2px; color:#cbd5e1; cursor:pointer; flex-shrink:0; }
    .bt-star:hover{ color:#f59e0b; }
    .bt-star.is-on{ color:#f59e0b; }
    .bt-ava{ width:34px; height:34px; border-radius:999px; flex-shrink:0; background:#F8F9FB; color:#E569B6; font-size:11px; font-weight:700; display:flex; align-items:center; justify-content:center; text-transform:uppercase; }
    .bt-ava.sm{ width:26px; height:26px; font-size:10px; }
    .bt-row-body{ min-width:0; flex:1; }
    .bt-row-line{ display:flex; align-items:center; justify-content:space-between; gap:8px; }
    .bt-row-party{ font-size:13px; font-weight:600; color:#334155; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bt-row-party.is-unread{ font-weight:800; color:#0f172a; }
    .bt-row-when{ font-size:10px; color:#94a3b8; white-space:nowrap; flex-shrink:0; }
    .bt-row-subj{ display:flex; align-items:center; gap:6px; font-size:12px; color:#475569; margin-top:1px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bt-row-subj.is-unread{ font-weight:700; color:#0f172a; }
    .bt-row-count{ font-size:10px; font-weight:700; color:#64748b; background:#DCEAE5; border-radius:999px; padding:0 6px; flex-shrink:0; }
    .bt-row-prev{ font-size:11px; color:#94a3b8; margin-top:1px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bt-row-dot{ width:7px; height:7px; border-radius:999px; background:#E569B6; margin-top:6px; flex-shrink:0; }
    .bt-empty{ padding:60px 16px; text-align:center; font-size:12px; color:#94a3b8; display:flex; flex-direction:column; align-items:center; gap:10px; }

    /* Reading pane */
    .bt-read{ background:#fff; border:1px solid #DCEAE5; border-radius:16px; overflow:hidden; display:flex; flex-direction:column; height:calc(100vh - 130px); }
    .bt-none{ flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px; font-size:13px; color:#94a3b8; }
    .bt-thread{ display:flex; flex-direction:column; height:100%; min-height:0; }
    .bt-thead{ padding:16px 22px; border-bottom:1px solid #EEF4F2; flex-shrink:0; }
    .bt-tsubj{ font-size:17px; font-weight:800; color:#0f172a; line-height:1.3; }
    .bt-tmeta{ display:flex; align-items:center; gap:8px; margin-top:7px; font-size:12px; color:#64748b; flex-wrap:wrap; }
    .bt-tparty{ font-weight:700; color:#334155; }
    .bt-temail, .bt-tcount{ color:#94a3b8; }
    .bt-msgs{ flex:1; overflow-y:auto; padding:18px 22px; display:flex; flex-direction:column; gap:12px; min-height:0; }
    .bt-bubble{ border:1px solid; border-radius:12px; padding:13px 15px; }
    .bt-bubble.in{ background:#EEF4F2; border-color:#DCEAE5; }
    .bt-bubble.out{ background:#F8F9FB; border-color:#DCEAE5; }
    .bt-bhead{ display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px; }
    .bt-bfrom{ font-size:12px; font-weight:700; color:#334155; }
    .bt-bubble.out .bt-bfrom{ color:#E569B6; }
    .bt-bwhen{ font-size:10px; color:#94a3b8; white-space:nowrap; }
    .bt-bbody{ font-size:13px; color:#334155; line-height:1.65; white-space:pre-line; }
    .bt-bfoot{ margin-top:8px; }
    .bt-pill{ font-size:10px; font-weight:600; color:#64748b; background:#fff; border:1px solid #DCEAE5; padding:2px 9px; border-radius:999px; }

    /* Reply */
    .bt-reply{ border-top:1px solid #EEF4F2; padding:14px 22px; flex-shrink:0; background:#fff; }
    .bt-reply-head{ display:flex; align-items:center; justify-content:space-between; margin-bottom:8px; }
    .bt-reply-to{ font-size:12px; color:#64748b; }
    .bt-sig-toggle{ display:flex; align-items:center; gap:6px; font-size:11px; font-weight:600; color:#64748b; cursor:pointer; }
    .bt-sig-toggle input{ accent-color:#E569B6; }
    .bt-reply textarea, .bt-compose-win textarea{ width:100%; font-size:13px; padding:11px 13px; border-radius:11px; background:#EEF4F2; border:1px solid #DCEAE5; color:#334155; resize:none; outline:none; font-family:inherit; line-height:1.6; }
    .bt-reply textarea:focus, .bt-compose-win textarea:focus, .bt-compose-win input:focus{ border-color:#E569B6; background:#fff; }
    .bt-reply-actions{ display:flex; align-items:center; justify-content:space-between; gap:10px; margin-top:8px; }
    .bt-reply-note{ font-size:11px; color:#94a3b8; }
    .bt-send{ display:inline-flex; align-items:center; gap:7px; padding:9px 18px; font-size:12.5px; font-weight:700; color:#fff; background:#E569B6; border:none; border-radius:11px; cursor:pointer; transition:background .15s; }
    .bt-send:hover{ background:#C94A9A; }

    /* Compose modal */
    .bt-compose-overlay{ position:fixed; inset:0; background:rgba(15,23,42,.35); z-index:60; display:flex; align-items:flex-end; justify-content:flex-end; padding:24px; }
    .bt-compose-win{ width:540px; max-width:100%; background:#fff; border-radius:14px; box-shadow:0 20px 50px rgba(15,23,42,.3); overflow:hidden; }
    .bt-compose-bar{ display:flex; align-items:center; justify-content:space-between; padding:12px 18px; background:#0f172a; color:#fff; font-size:13px; font-weight:700; }
    .bt-compose-x{ border:none; background:transparent; color:#fff; font-size:22px; line-height:1; cursor:pointer; }
    .bt-compose-win form{ padding:14px 18px 18px; }
    .bt-compose-field{ display:flex; align-items:center; gap:10px; border-bottom:1px solid #EEF4F2; padding:8px 0; }
    .bt-compose-field label{ font-size:12px; font-weight:700; color:#94a3b8; width:56px; }
    .bt-compose-field input{ flex:1; border:none; outline:none; font-size:13px; color:#334155; }
    .bt-compose-win textarea{ margin-top:12px; }
    .bt-compose-foot{ display:flex; align-items:center; gap:16px; margin-top:14px; }

    /* Toast */
    .bt-toast{ position:fixed; top:20px; right:20px; z-index:70; background:#0f172a; color:#fff; font-size:13px; font-weight:600; padding:12px 18px; border-radius:12px; box-shadow:0 10px 30px rgba(15,23,42,.3); }
</style>

<script>
    function inbox() {
        const SIG = "\n\n" + @json($signature ?: "—\nSerenity Cares\n · noreply@serenitycaresmi.com");
        const CSRF = "{{ csrf_token() }}";
        return {
            threads: @json($threads),
            current: null,
            folder: 'inbox',
            q: '',
            composeOpen: false,
            replyBody: '',
            composeTo: '',
            composeSubject: '',
            composeBody: '',
            sigOn: true,
            sigOnCompose: true,
            SIG,

            get folders() {
                const inbox = this.threads.length;
                const sent = this.threads.filter(t => !t.last_inbound).length;
                const starred = this.threads.filter(t => t.starred).length;
                const mail = (name)=> {
                    const icons = {
                        inbox:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>',
                        star:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>',
                        sent:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>',
                        draft:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
                        spam:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
                        trash:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
                    };
                    return icons[name];
                };
                return [
                    { key:'inbox',   label:'Inbox',   count:inbox,   icon:mail('inbox') },
                    { key:'starred', label:'Starred', count:starred, icon:mail('star') },
                    { key:'sent',    label:'Sent',    count:sent,    icon:mail('sent') },
                    { key:'drafts',  label:'Drafts',  count:0,       icon:mail('draft') },
                    { key:'spam',    label:'Spam',    count:0,       icon:mail('spam') },
                    { key:'trash',   label:'Trash',   count:0,       icon:mail('trash') },
                ];
            },

            currentFolderLabel() {
                const f = this.folders.find(x => x.key === this.folder);
                return f ? f.label : 'Inbox';
            },

            visible() {
                let list = this.threads;
                if (this.folder === 'sent') list = list.filter(t => !t.last_inbound);
                else if (this.folder === 'starred') list = list.filter(t => t.starred);
                else if (this.folder === 'drafts' || this.folder === 'spam' || this.folder === 'trash') list = [];
                const q = this.q.trim().toLowerCase();
                if (q) {
                    list = list.filter(t =>
                        (t.party || '').toLowerCase().includes(q) ||
                        (t.subject || '').toLowerCase().includes(q) ||
                        (t.preview || '').toLowerCase().includes(q)
                    );
                }
                return list;
            },

            init() {
                if (this.threads.length) this.select(this.threads[0]);
            },

            select(t) {
                this.current = t;
                t.unread = false;
                this.sigOn = true;
                this.replyBody = this.SIG;
            },

            applySig() {
                const body = this.replyBody.replace(this.SIG, '');
                this.replyBody = this.sigOn ? (body + this.SIG) : body;
            },

            toggleStar(t) {
                t.starred = !t.starred;
                fetch('{{ url('communications/inbox') }}/' + t.id + '/star', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                }).then(r => r.json()).then(d => { t.starred = !!d.starred; }).catch(() => { t.starred = !t.starred; });
            },
            isStarred(t) { return !!t.starred; },

            openCompose() {
                this.composeTo = '';
                this.composeSubject = '';
                this.sigOnCompose = true;
                this.composeBody = this.SIG;
                this.composeOpen = true;
            },
            applySigCompose() {
                const body = this.composeBody.replace(this.SIG, '');
                this.composeBody = this.sigOnCompose ? (body + this.SIG) : body;
            },

            isInbound(m) { return (m.to || '').indexOf('Supportive Solutions') === 0 || (m.to || '').indexOf('Serenity Cares') === 0; },
            replyUrl() { return '{{ url('communications/inbox') }}/' + (this.current ? this.current.reply_to : '') + '/reply'; },
        };
    }
</script>
@endsection
