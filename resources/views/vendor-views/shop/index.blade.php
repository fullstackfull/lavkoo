@extends('layouts.vendor.app')

@section('title', translate('Shop_Settings'))

@section('content')
    @php
        use App\Services\Marketplace\OpenDoors;
        use Illuminate\Support\Carbon;

        $doors = app(OpenDoors::class);
        $mayChange = $doors->may('shop_settings.manage');

        $isAway = (bool) checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $shop);
        $stands = $shop?->temporary_close == 1 ? 'closed' : ($isAway ? 'holiday' : 'open');
        $hasDays = $shop->vacation_duration_type !== 'until_change' && $shop->vacation_start_date && $shop->vacation_end_date;
        $leaves = $hasDays ? Carbon::parse($shop->vacation_start_date) : null;
        $returns = $hasDays ? Carbon::parse($shop->vacation_end_date) : null;
        $isPlanned = $shop->vacation_status == 1 && !$isAway && $leaves?->isFuture();
        $cover = getStorageImages(path: $shop->banner_full_url, type:'backend-banner', source: dynamicAsset('public/assets/new/back-end/img/inhouse-banner.webp'));
        $face = $shop->image == 'def.png' ? dynamicAsset(path: 'public/assets/back-end/img/placeholder/shop.png') : getStorageImages(path: $shop->image_full_url,type: 'backend-basic');
    @endphp
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Shop_Settings')">
            <x-slot:actions>
                <x-k.button :href="route('vendor-shop',['slug' => $shop['slug']])" target="_blank" icon="external">{{ translate('Visit_Website') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('vendor-views.shop.inline-menu')

        <section class="k-meets is-{{ $stands }}" aria-labelledby="shop-name">
            <div class="k-meets__cover">
                <img src="{{ $cover }}" alt="" width="1600" height="600">
                <i class="k-meets__shutter" aria-hidden="true"></i>
                @if ($mayChange)<a class="k-meets__change" href="{{ route('vendor.shop.update', [$shop->id]) }}#shop-cover"><x-k.icon name="camera" :size="17" /><span>{{ translate('change_the_cover') }}</span></a>@endif
            </div>
            <p class="k-meets__sign"><span>{{ ['open' => translate('open_for_customers'), 'closed' => translate('closed_now'), 'holiday' => translate('on_holiday')][$stands] }}</span></p>
            <div class="k-meets__face">
                <a @if ($mayChange) href="{{ route('vendor.shop.update', [$shop->id]) }}#shop-logo" @endif aria-label="{{ translate('change_the_picture_of_the_shop') }}"><img src="{{ $face }}" alt="" width="152" height="176">@if ($mayChange)<i aria-hidden="true"><x-k.icon name="camera" :size="17" /></i>@endif</a>
            </div>
            <div class="k-meets__who">
                <h2 id="shop-name" dir="auto">{{ $shop['name'] }}</h2>
                <p>
                    @if ($averageRating > 0)
                        <span class="k-meets__stars" style="--k-stars: {{ round($averageRating / 5 * 100, 1) }}%"><i aria-hidden="true"></i><b class="k-num">{{ number_format($averageRating, 1) }}</b><span class="visually-hidden">{{ translate('of') }} 5</span></span>
                    @endif
                    <span>{{ translate('in_the_street_since') }} {{ dateForItsReaders(Carbon::parse($shop['created_at'] ?? $shop['updated_at']), 'j F Y') }}</span>
                </p>
            </div>
            @if ($mayChange)<x-k.button class="k-meets__edit" variant="primary" icon="edit" :href="route('vendor.shop.update', [$shop->id])">{{ translate('Edit_Information') }}</x-k.button>@endif
            <ul class="k-meets__holds">
                @if ($doors->may('products.view'))<li><a href="{{ route('vendor.products.list', ['type' => 'all']) }}"><b class="k-num">{{ number_format($totalProducts) }}</b><span>{{ translate('products') }}</span></a></li>@endif
                @if ($doors->may('orders.view'))<li><a href="{{ route('vendor.orders.list', ['all']) }}"><b class="k-num">{{ number_format($totalOrders) }}</b><span>{{ translate('orders') }}</span></a></li>@endif
                @if ($doors->may('reviews.view'))<li><a href="{{ route('vendor.reviews.index') }}"><b class="k-num">{{ number_format($totalReviews) }}</b><span>{{ translate('reviews_in_all') }}</span></a></li>@endif
                @if($shop?->tax_identification_number && $shop?->tin_expire_date)
                    <li class="k-meets__tax"><a href="{{ route('vendor.shop.other-setup') }}#tax"><b><bdi>{{ $shop?->tax_identification_number }}</bdi></b><span>{{ translate('TIN') }}, {{ translate('Exp') }} {{ dateForItsReaders($shop?->tin_expire_date, 'j F Y') }}</span></a></li>
                @endif
                @if ($doors->may('products.manage'))<li class="k-meets__new"><a href="{{ route('vendor.products.add') }}" target="_blank"><i><x-k.icon name="plus" :size="18" /></i><span>{{ translate('New_Product') }}</span></a></li>@endif
            </ul>
        </section>

        {{-- Shutting the shop and planning its days away belong to whoever may change the shop. --}}
        @if ($mayChange)
            <div class="k-latch">
                <form action="{{ route('vendor.shop.close-shop-temporary') }}" method="POST" id="vendor-temporary-close-form" class="k-latch__part">
                    @csrf
                    <input type="hidden" name="id" value="{{ $shop->id }}">
                    <div class="k-latch__head">
                        <h2><label for="shop-is-open">{{ $shop?->temporary_close == 1 ? translate('your_shop_is_closed') : ($isAway ? translate('your_shop_takes_orders_again_after_the_holiday') : translate('your_shop_takes_orders')) }}</label></h2>
                        <label class="switcher">
                            <input type="checkbox" class="switcher_input custom-modal-plugin" id="shop-is-open"
                                   name="status" value="1"
                                   {{ !isset($shop->temporary_close) || $shop->temporary_close != 1 ? 'checked' : '' }}
                                   data-modal-type="input-change-form"
                                   data-modal-form="#vendor-temporary-close-form"
                                   data-on-title="{{ asked(translate('open_the_shop_again')) }}"
                                   data-off-title="{{ asked(translate('close_the_shop_for_now')) }}"
                                   data-on-message="<p>{{ translate('customers_see_your_products_and_can_order_from_you') }}</p>"
                                   data-off-message="<p>{{ translate('customers_see_that_you_are_closed_and_cannot_order_until_you_open_again') }}</p>"
                                   data-on-button-text="{{ translate('open_the_shop') }}"
                                   data-off-button-text="{{ translate('close_the_shop') }}">
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                    @if($shop->vacation_status != 1 && $shop?->temporary_close != 1)
                        <p>{{ translate('customers_see_your_products_and_can_order_from_you') }}</p>
                    @endif
                    @if($shop?->temporary_close == 1)
                        <p>{{ translate('customers_see_that_you_are_closed_and_cannot_order_until_you_open_again') }}</p>
                    @elseif ($shop->vacation_status == 1)
                        <p>{{ $isAway ? translate('the_holiday_beside_this_holds_the_orders_back') : translate('customers_see_your_products_and_can_order_from_you') }}</p>
                    @endif
                </form>

                <section class="k-latch__part">
                    <div class="k-latch__head">
                        <h2>{{ $isAway ? translate('the_shop_is_on_holiday') : ($isPlanned ? translate('a_holiday_is_planned') : translate('no_holiday_is_planned')) }}</h2>
                        <x-k.button data-toggle="offcanvas" data-target=".offcanvas-vacation-mode" icon="calendar">{{ $isAway || $isPlanned ? translate('change_the_holiday') : translate('plan_a_holiday') }}</x-k.button>
                    </div>
                    @if($shop->vacation_status == 1 && date('Y-m-d') >= $shop->vacation_start_date && date('Y-m-d') <= $shop->vacation_end_date)
                        <p>{{ translate('customers_see_your_products_but_cannot_order_until') }} <b>{{ dateForItsReaders(Carbon::parse($shop->vacation_end_date), 'j F') }}</b></p>
                    @elseif ($isAway)
                        <p>{{ $returns ? translate('customers_see_your_products_but_cannot_order_until') . ' ' . dateForItsReaders($returns, 'j F') : translate('customers_see_your_products_but_cannot_order_until_you_end_it') }}</p>
                    @elseif ($isPlanned)
                        <p>{{ translate('it_goes_on_holiday_on') }} <b>{{ dateForItsReaders($leaves, 'j F') }}</b> {{ translate('until') }} <b>{{ dateForItsReaders($returns, 'j F') }}</b></p>
                    @else
                        <p>{{ translate('choose_the_days_and_the_shop_stops_and_begins_again_by_itself') }}</p>
                    @endif
                    @include('vendor-views.shop.partials._days-away', ['away' => $isAway || $isPlanned, 'from' => $leaves, 'to' => $returns])
                </section>
            </div>

            @include("vendor-views.shop.partials._vacation-mode-offcanvas")
            @include("layouts.vendor.partials.offcanvas._shop_settings")
        @endif
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/business-settings/shop-settings.js') }}"></script>
@endpush
