{{--
  Permission checkboxes. Vars: $groups, $name (input name, e.g. "boxes[]"), $model (Alpine array name),
  $defaultsExpr (Alpine expression for the type defaults, or null), $editable (bool), $grantable (array|null)
--}}
<div class="sp-pgrid">
@foreach($groups as $gk => $g)
  <div class="sp-pgroup">
    <h4>{{ $g['label'] }} <span x-text="{{ json_encode(array_keys($g['boxes'])) }}.filter(b => {{ $model }}.includes(b)).length + '/{{ count($g['boxes']) }}'"></span></h4>
    @foreach($g['boxes'] as $bk => $b)
      @php $locked = ! $editable || ($grantable !== null && ! in_array($bk, $grantable, true)); @endphp
      <label class="sp-cb {{ $locked ? 'is-locked' : '' }}" @if($locked && $editable) title="You can’t give access you don’t have yourself" @endif>
        <input type="checkbox" name="{{ $name }}" value="{{ $bk }}" x-model="{{ $model }}" @disabled($locked)>
        @if($locked && $editable)<template x-if="{{ $model }}.includes('{{ $bk }}')"><input type="hidden" name="{{ $name }}" value="{{ $bk }}"></template>@endif
        <span>{{ $b[0] }}
          @if($defaultsExpr)<em class="sp-chg" x-show="{{ $defaultsExpr }}.includes('{{ $bk }}') !== {{ $model }}.includes('{{ $bk }}')" x-cloak>changed</em>@endif
          @if($b[1])<small>{{ $b[1] }}</small>@endif
        </span>
      </label>
    @endforeach
  </div>
@endforeach
</div>
