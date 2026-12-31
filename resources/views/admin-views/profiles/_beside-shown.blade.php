{{-- What stands beside a product of a list: $shown of `BesideAProduct::of`. --}}
@if ($shown['kind'] === 'picture')
    <img class="k-people__shown" src="{{ $shown['address'] }}" alt="{{ translate('picture') }}" loading="lazy">
@elseif ($shown['kind'] === 'film')
    <video class="k-people__shown" src="{{ $shown['address'] }}" controls muted playsinline preload="metadata"></video>
@else
    <iframe class="k-people__shown is-wide" src="{{ $shown['address'] }}" title="{{ translate('a_film_from_youtube') }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
@endif
