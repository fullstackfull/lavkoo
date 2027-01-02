{{-- What is different, a line for each: what it is about, what it said and what it says. --}}
<ul class="k-differs">
    @foreach ($changes as $change)
        @php($said = $words->of(change: $change))
        <li class="is-{{ $change->kind }}">
            <div class="k-differs__what"><b>{{ $said['what'] }}</b><span>{{ $said['field'] }}</span></div>
            <div class="k-differs__was">@if ($change->kind !== 'added')<del>{{ $said['from'] }}</del>@endif @if ($change->kind !== 'removed')<ins>{{ $said['to'] }}</ins>@endif</div>
            @if (count($change->markets ?? []) > 1)<small>{{ $said['where'] }}</small>@endif
        </li>
    @endforeach
</ul>
