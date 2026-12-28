{{-- A notice of the platform, opened from the bell. It says what the notice says; one without a text of its own is that of a new look of the website. --}}
@php
    $said = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) $data->description)));
@endphp
<button type="button" class="k-dialog__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
@if ($data->image)
    <img class="k-dialog__picture" src="{{ getStorageImages(path: $data->image_full_url, type: 'backend-basic') }}" alt="">
@endif
<header class="k-dialog__head k-dialog__notice">
    <small>@if ($companyName !== ''){{ translate('from') }} <bdi>{{ $companyName }}</bdi>{{ getDefaultLanguage() === 'en' ? ',' : '،' }} @endif{{ $data->created_at->diffforHumans() }}</small>
    <h2><bdi>{{ $said === '' ? translate('the_website_has_a_new_look') : translateIfKnown($data->title) }}</bdi></h2>
    @if ($said === '')
        <p>{{ translate('open_your_shop_and_see_whether_its_pictures_still_fit_a_picture_that_does_not_can_be_cut_and_uploaded_again') }}</p>
    @else
        <p class="k-dialog__said" dir="auto">{{ $said }}</p>
    @endif
</header>
<div class="modal-footer" id="notify_all_the_sellers_area">
    <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('close') }}</button>
    @if ($shop?->slug)
        <a class="k-btn k-btn--primary" target="_blank" href="{{ route('vendor-shop',['slug'=>$shop->slug]) }}">{{ translate('visit_store') }}</a>
    @endif
</div>
