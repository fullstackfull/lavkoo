{{-- Who stands behind the shop, how to reach them, and their tax paper. Expects `seller`. --}}
@php
    $shop = $seller->shop;
    $certificate = $shop?->tin_certificate;
    $certificateIsThere = $certificate && file_exists(base_path('storage/app/public/shop/documents/' . $certificate));
    $expires = $shop?->tin_expire_date;
@endphp
<section class="k-behind">
    <h2 class="k-title">{{ translate('who_stands_behind_it') }}</h2>
    <p class="k-behind__name" dir="auto">{{ $seller['f_name'] . ' ' . $seller['l_name'] }}</p>
    <ul class="k-behind__reach">
        @if ($seller['phone'])<li><x-k.icon name="phone" :size="17" /> <a dir="ltr" href="tel:{{ $seller['phone'] }}">{{ $seller['phone'] }}</a></li>@endif
        @if ($shop?->contact && $shop->contact !== $seller['phone'])<li><x-k.icon name="store" :size="17" /> <a dir="ltr" href="tel:{{ $shop->contact }}">{{ $shop->contact }}</a></li>@endif
        <li><x-k.icon name="mail" :size="17" /> <a dir="ltr" href="mailto:{{ $seller['email'] }}">{{ $seller['email'] }}</a></li>
        @if ($shop?->address)<li><x-k.icon name="pin" :size="17" /> <span dir="auto">{{ $shop->address }}</span></li>@endif
    </ul>
    <div @class(['k-behind__tax', 'is-missing' => empty($shop?->tax_identification_number) && empty($expires)])>
        @if (empty($seller?->shop?->tax_identification_number) && empty($seller?->shop?->tin_expire_date))
            <x-k.icon name="alert" :size="18" /> <span>{{ translate('No_TIN_added') }}</span>
        @else
            <span class="k-behind__paper">{{ translate('tin_number') }} <b class="k-num">{{ $shop?->tax_identification_number ?? '-' }}</b></span>
            <span @class(['is-late' => $expires?->isPast()])>{{ translate('expire_date') }}: {{ $expires ? dateForItsReaders($expires, 'j F Y') : '-' }}</span>
        @endif
        @if ($seller?->shop?->tin_certificate)
            @if ($certificateIsThere)
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ dynamicStorage(path: 'storage/app/public/shop/documents/' . $certificate) }}" title="{{ $certificate }}" download><x-k.icon name="download" :size="16" /> {{ translate('TIN_Certificate') }}</a>
            @endif
        @endif
    </div>
</section>
