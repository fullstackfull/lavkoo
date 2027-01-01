{{-- What is different, a line for each: the company, what it said and what it says. --}}
<ul class="k-differs">
    @foreach ($changes as $change)
        @php($said = $words->of(change: $change))
        <li class="is-changed">
            <div class="k-differs__what"><b><bdi>{{ $said['what'] }}</bdi></b><span>{{ $said['field'] }}</span></div>
            <div class="k-differs__was"><del>{{ $said['from'] }}</del> <ins>{{ $said['to'] }}</ins></div>
        </li>
    @endforeach
</ul>
