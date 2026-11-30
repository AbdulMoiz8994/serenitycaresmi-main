@extends('pages.settings.shell')

@section('settings_body')
@include('pages.settings.partials.flash')
<div class="st-card" style="border:0;padding:0">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:12px">
        <div>
            <h2 style="font-size:20px">Change history</h2>
            <p class="d" style="margin:2px 0 0">Every settings change: who, when, and old → new. Undo puts the old value back and is logged too. Logins and keys only show that they changed, never the value.</p>
        </div>
        <form method="GET" action="{{ route('settings.history') }}" style="margin-left:auto" data-no-review>
            <select name="section" onchange="this.form.submit()" class="st-find" style="width:auto;margin:0">
                <option value="">All sections</option>
                @foreach($sections as $s)
                    <option value="{{ $s->section }}" @selected($section === $s->section)>{{ $s->section_label ?: $s->section }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="st-tw">
        <table class="st-table">
            <thead><tr><th style="width:150px">When</th><th style="width:150px">Who</th><th style="width:160px">Section</th><th>Change</th><th style="width:90px"></th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('M j · g:i a') }}</td>
                    <td>{{ $r->user_name ?? 'System' }}</td>
                    <td>{{ $r->section_label ?: $r->section }}</td>
                    <td>
                        {{ $r->summary }}
                        @if($r->is_secret)<span class="st-chip" style="margin-left:6px">value hidden</span>@endif
                        @if($r->event === 'undo')<span class="st-chip ok" style="margin-left:6px">undo</span>@endif
                        @if($r->undone_at)<span class="st-chip" style="margin-left:6px">undone {{ \Illuminate\Support\Carbon::parse($r->undone_at)->format('M j') }}</span>@endif
                    </td>
                    <td>
                        @if($r->undoable && ! $r->undone_at)
                            <form method="POST" action="{{ route('settings.history.undo', $r->id) }}" data-lock="1" data-section="Change history">
                                @csrf
                                <button type="submit" class="st-btn sm">Undo</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:#7b8b87;padding:28px">No changes recorded yet. Saves from now on show up here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:12px">{{ $rows->links() }}</div>
</div>
@endsection
