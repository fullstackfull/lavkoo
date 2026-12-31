{{-- The ways a link is passed on, and the link itself to be taken. --}}
<x-lk.area name="voices" script />
<button type="button" class="lk-btn is-main lk-share__send" data-lk-send="{{ $link }}"><x-lk.icon name="external" />{{ translate('choose_who_gets_it') }}</button>
<ul class="lk-share">
    <li><button type="button" class="share-on-social-media" data-action="{{ $link }}" data-social-media-name="api.whatsapp.com/send?text="><i class="fa fa-whatsapp" aria-hidden="true"></i>{{ translate('WhatsApp') }}</button></li>
    <li><button type="button" class="share-on-social-media" data-action="{{ $link }}" data-social-media-name="facebook.com/sharer/sharer.php?u="><i class="fa fa-facebook" aria-hidden="true"></i>{{ translate('Facebook') }}</button></li>
    <li><button type="button" class="share-on-social-media" data-action="{{ $link }}" data-social-media-name="twitter.com/intent/tweet?text="><i class="lk-share__x" aria-hidden="true"></i>X</button></li>
    <li><button type="button" class="share-on-social-media" data-action="{{ $link }}" data-social-media-name="linkedin.com/shareArticle?mini=true&url="><i class="fa fa-linkedin" aria-hidden="true"></i>LinkedIn</button></li>
</ul>
@if (isset($link))
    <p class="lk-share__link"><bdi dir="ltr">{{ $link }}</bdi><button type="button" class="lk-btn is-quiet is-small click-to-copy-data-value" data-value="{{ $link }}"><x-lk.icon name="copy" /><span data-lk-word aria-live="polite">{{ translate('copy') }}</span></button></p>
@endif
