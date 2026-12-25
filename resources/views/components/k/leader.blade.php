@props(['href', 'image', 'name', 'round' => false])
<li>
    <a href="{{ $href }}" class="k-leader">
        <img src="{{ $image }}" alt="" width="40" height="40" loading="lazy" @class(['k-leader__image', 'is-round' => $round])>
        <span class="k-leader__who">
            <span class="k-leader__name">{{ $name }}</span>
            @isset($sub)<span class="k-leader__sub">{{ $sub }}</span>@endisset
        </span>
        <span class="k-leader__value k-num">{{ $slot }}</span>
    </a>
</li>
