{{-- The picture or film somebody shows beside a product of their list: $shown of `BesideAProduct::of`, $product. Nothing of a film is fetched before it is in view. --}}
@if ($shown['kind'] === 'link')
    <div class="lk-person__beside is-wide"><iframe src="{{ $shown['address'] }}" title="{{ $product->name }}" loading="lazy" allow="encrypted-media; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>
@elseif ($shown['kind'] === 'film')
    <div class="lk-person__beside" data-lk-film>
        <video src="{{ $shown['address'] }}" muted playsinline loop controls preload="none" aria-label="{{ $product->name }}" data-autoplay="1"></video>
        <button type="button" class="lk-film__play" data-play="{{ translate('play_the_film') }}" data-pause="{{ translate('stop_the_film') }}" aria-label="{{ translate('play_the_film') }}"></button>
    </div>
@else
    <div class="lk-person__beside"><img src="{{ $shown['address'] }}" alt="{{ $product->name }}" loading="lazy" decoding="async"></div>
@endif
