@extends('layouts.vendor.app')

@section('title', translate('coupon_Add'))

@php
    use App\Services\Coupon\CouponsOfAShop;
    use App\Services\Storefront\CouponCountry;

    $written = CouponCountry::amountsOfEach(coupons: collect($coupons->items())->concat($platformCoupons));
@endphp

@section('content')
    <x-k.area name="offers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('coupons')">
            @if ($coupons->total() > 0)
                <x-slot:actions><a class="k-btn k-btn--secondary" href="#coupons-of-the-shop"><x-k.icon name="ticket" :size="16" /> {{ translate('the_coupons_of_your_shop') }} <span class="k-tab__count k-num">{{ $coupons->total() }}</span></a></x-slot:actions>
            @endif
        </x-k.page-header>

        <x-k.bench>
            <form action="{{ route('vendor.coupon.add') }}" method="post" class="k-pane k-sheet k-coupon-sheet">
                @csrf
                @include('vendor-views.partials._market-of-a-new-row')
                <input type="hidden" value="seller" name="coupon_bearer">
                @include('vendor-views.coupon.partials._fields')
                <x-k.save making>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn--primary px-4">{{ translate('add_the_coupon') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('vendor-views.coupon.partials._ticket')</x-slot:side>
        </x-k.bench>

        <x-k.data-view class="k-purse" id="coupons-of-the-shop" :title="translate('the_coupons_of_your_shop')" :count="$coupons->total()" searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Title_or_Code_or_Discount_Type')" :searchable="$coupons->total() > 0 || requestString('searchValue') !== ''">
            @if ($coupons->total() > 0)
                <x-slot:actions>
                    <a class="k-btn k-btn--secondary" href="{{ route('vendor.coupon.export', ['searchValue' => request('searchValue')]) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
                </x-slot:actions>
            @endif

            <div class="k-purse__tickets">
                @foreach ($coupons as $coupon)
                    @php($vendorOwnsCoupon = CouponsOfAShop::areKeptApart() || $coupon->added_by == 'seller' || ($coupon->added_by == 'admin' && $coupon->coupon_bearer == 'seller' && $coupon->seller_id == auth('seller')->id()))
                    @include('vendor-views.coupon.partials._of-the-shop', ['amounts' => $written[$coupon['id']]])
                @endforeach
            </div>

            @if (count($coupons) == 0)
                <x-k.empty :scene="request('searchValue') ? 'search_none' : 'ticket'" :title="translate(request('searchValue') ? 'no_coupon_found' : 'your_shop_has_no_coupon_yet')"
                           :text="translate(request('searchValue') ? 'no_coupon_matches_your_search' : 'the_first_one_is_made_above_and_stands_here_afterwards')" />
            @endif

            @if ($coupons->hasPages())
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $coupons->firstItem() }}–{{ $coupons->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $coupons->total() }}</span></span>
                    <div>{!! $coupons->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>

        @if ($platformCoupons->isNotEmpty())
            <section class="k-purse k-purse--platform" id="platform-coupons">
                <h2 class="k-title">{{ translate('coupons_of_the_platform_that_apply_to_your_shop') }} <span class="k-tab__count k-num">{{ $platformCoupons->count() }}</span></h2>
                <ul class="k-purse__stubs">
                    @foreach ($platformCoupons as $platformCoupon)
                        <li>
                            <span class="k-stub">@if ($platformCoupon['coupon_type'] == 'free_delivery')<small>{{ translate('free_delivery') }}</small>@else<span class="k-num">{{ $written[$platformCoupon['id']]['discount'] }}</span>@endif</span>
                            <span class="k-purse__what">
                                <strong dir="auto">{{ $platformCoupon['title'] }}</strong>
                                <span><code>{{ $platformCoupon['code'] }}</code>@if ($platformCoupon['coupon_type'] == 'first_order') <span>{{ translate('first_Order') }}</span>@endif</span>
                            </span>
                            <x-k.term :from="$platformCoupon['start_date']" :to="$platformCoupon['expire_date']" />
                            <span class="k-purse__payer">@if ($platformCoupon['coupon_bearer'] != 'inhouse' && \App\Services\DiscountShares\DiscountAgreements::areKept())<a href="{{ route('vendor.platform-offers.index') }}">{{ translate('what_your_shop_is_asked_to_pay') }}</a>@else{{ translate('discount_bearer') }}: {{ $platformCoupon['coupon_bearer'] == 'inhouse' ? translate('admin') : translate('your_shop') }}@endif</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="modal fade k-dialog" id="quick-view" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ translate('coupon') }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content" id="quick-view-modal"></div>
            </div>
        </div>
    </div>

    <span id="get-detail-url" data-url="{{ route('vendor.coupon.quick-view') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/coupon.js') }}"></script>
@endpush
