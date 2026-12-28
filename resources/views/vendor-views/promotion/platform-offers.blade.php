@extends('layouts.vendor.app')

@section('title', translate('offers_of_the_platform'))

@use('App\Services\DiscountShares\PlatformOffer')

@section('content')
    @php([$waiting, $answered] = $offers->partition(static fn (PlatformOffer $offer): bool => $offer->state === PlatformOffer::WAITING))
    <x-k.area name="offers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('offers_of_the_platform')"
                         :subtitle="translate('the_platform_pays_for_each_of_these_discounts_until_your_shop_agrees_to_pay_its_part')" />

        {{-- The post of the shop: letters that wait lie open, answered ones are closed under their seal. --}}
        @foreach ($waiting as $offer)
            @include('vendor-views.promotion.partials._letter')
        @endforeach

        @if ($offers->isEmpty())
            <section class="k-no-post">
                <span class="k-envelope__paper" aria-hidden="true"></span>
                <div>
                    <h2>{{ translate('no_offer_of_the_platform_asks_your_shop_to_pay') }}</h2>
                    <p>{{ translate('a_new_offer_arrives_here_as_a_letter_and_costs_your_shop_nothing_before_you_agree') }}</p>
                </div>
            </section>
        @endif

        @if ($answered->isNotEmpty())
            <section class="k-post">
                <h2>{{ translate('offers_you_answered') }}</h2>
                <ul class="k-post__envelopes">
                    @foreach ($answered as $offer)
                        @include('vendor-views.promotion.partials._envelope')
                    @endforeach
                </ul>
            </section>
        @endif

        @include('vendor-views.promotion.partials._contract')

        @if ($history->total() > 0)
            @include('vendor-views.promotion.partials._post-book')
        @endif
    </div>
@endsection
