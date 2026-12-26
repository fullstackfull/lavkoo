@include('theme-sections.partials.heading')
<ul class="lk-social is-{{ $s['style'] }} is-{{ $s['size'] }}">
    @foreach ($accounts as $account)
        <li><a href="{{ $account->link }}" target="_blank" rel="noopener" @if ($s['style'] === 'icons') aria-label="{{ translate($account->name) }}" @endif>
            @if ($s['style'] !== 'names')<i class="{{ $account->icon }}" aria-hidden="true"></i>@endif
            @if ($s['style'] !== 'icons')<span>{{ translate($account->name) }}</span>@endif
        </a></li>
    @endforeach
</ul>
