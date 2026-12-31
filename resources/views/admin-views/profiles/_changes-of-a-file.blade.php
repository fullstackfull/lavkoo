{{-- What a file would change, one beneath the other: before and after. Pass $changes. --}}
<ul class="k-carried__list">
    @foreach ($changes as $change)
        <li>
            <b>{{ $change['what'] }}</b>
            <span><s><bdi>{{ $change['from'] }}</bdi></s> <bdi class="k-carried__to">{{ $change['to'] }}</bdi></span>
        </li>
    @endforeach
</ul>
