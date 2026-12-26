@extends('layouts.vendor.app')

@section('title', translate('offers_of_the_platform'))

@use('App\Models\DiscountAgreement')
@use('App\Services\DiscountShares\PlatformOffer')

@php($toneOfState = [PlatformOffer::WAITING => 'warning', PlatformOffer::AGREED => 'success', PlatformOffer::AGREED_BEFOREHAND => 'success', PlatformOffer::REFUSED => 'neutral'])

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('offers_of_the_platform')"
                         :subtitle="translate('the_platform_pays_for_each_of_these_discounts_until_your_shop_agrees_to_pay_its_part')" />

        <div class="k-card mb-3">
            <div class="k-card__head"><h3 class="k-card__title">{{ translate('what_your_shop_is_asked_to_pay') }}</h3></div>
            <div class="k-table-wrap">
                <table class="k-table">
                    <thead>
                    <tr>
                        <th>{{ translate('offers') }}</th>
                        <th>{{ translate('what_your_shop_is_asked_to_pay') }}</th>
                        <th>{{ translate('status') }}</th>
                        <th>{{ translate('action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($offers as $offer)
                        <tr>
                            <td>
                                @include('partials.promotion._terms-of-an-offer', ['terms' => $offer->terms, 'coupon' => $offer->coupon])
                                @if ($offer->products !== [])
                                    <div class="k-text-subtle">{{ translate('your_products_in_the_set') }}: {{ collect($offer->products)->pluck('name')->implode(', ') }}</div>
                                @endif
                            </td>
                            <td>
                                <strong><span class="k-num">{{ $offer->terms->shopPercent }}%</span> {{ translate('of_the_discount') }}</strong>
                                @if ($offer->terms->theShopsPartOfAHundred() !== null)
                                    <div class="k-text-subtle">{{ translate('of_every_100_sold') }}: <span class="k-num">{{ $offer->terms->theShopsPartOfAHundred() }}</span></div>
                                @endif
                            </td>
                            <td>
                                <x-k.badge :tone="$toneOfState[$offer->state]">{{ translate('offer_' . $offer->state) }}</x-k.badge>
                                <div class="k-text-subtle">{{ translate($offer->theShopPaysNow() ? 'your_shop_pays_its_part' : 'the_platform_pays_all_of_it') }}</div>
                                @if ($offer->decision !== null)
                                    <div class="k-text-subtle">{{ $offer->decision->decided_by_name }} · <span class="k-num">{{ $offer->decision->created_at?->format('Y-m-d H:i') }}</span></div>
                                @endif
                            </td>
                            <td>
                                <form action="{{ route('vendor.platform-offers.answer') }}" method="post" class="d-flex gap-2 flex-wrap">
                                    @csrf
                                    <input type="hidden" name="offer" value="{{ $offer->key() }}">
                                    @if (!$offer->theShopPaysNow())
                                        <button type="submit" class="k-btn k-btn--primary k-btn--sm" name="decision" value="{{ DiscountAgreement::ACCEPTED }}">{{ translate('agree_to_pay_this_part') }}</button>
                                    @endif
                                    @if ($offer->state !== PlatformOffer::REFUSED)
                                        <button type="submit" class="k-btn k-btn--secondary k-btn--sm" name="decision" value="{{ DiscountAgreement::REFUSED }}">{{ translate($offer->theShopPaysNow() ? 'stop_paying_for_it' : 'refuse_to_pay') }}</button>
                                    @endif
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($offers->isEmpty())
                    <x-k.empty icon="check" :title="translate('no_offer_of_the_platform_asks_your_shop_to_pay')" />
                @endif
            </div>
        </div>

        <div class="k-card mb-3">
            <div class="k-card__body">
                <h3 class="k-card__title">{{ translate('agree_beforehand') }}</h3>
                <p class="k-text-subtle">{{ translate('for_percentage_discounts_within_these_bounds_you_are_not_asked_each_time_an_answer_to_one_offer_goes_before_this') }}</p>
                @if ($standing !== null)
                    <p>
                        <x-k.badge tone="success">{{ translate('offer_agreed_beforehand') }}</x-k.badge>
                        {{ translate('the_most_your_shop_pays_of_a_discount') }}: <span class="k-num">{{ $standing->terms['shop_percent_up_to'] }}%</span> ·
                        {{ translate('the_largest_discount') }}: <span class="k-num">{{ $standing->terms['discount_percent_up_to'] }}%</span> ·
                        {{ translate('until') }}: <span class="k-num">{{ $standing->terms['until'] }}</span>
                        <span class="k-text-subtle">({{ $standing->decided_by_name }} · <span class="k-num">{{ $standing->created_at?->format('Y-m-d H:i') }}</span>)</span>
                    </p>
                @endif
                @if ($isTheOwner)
                    <form action="{{ route('vendor.platform-offers.agree-beforehand') }}" method="post">
                        @csrf
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label" for="shop-percent-up-to">{{ translate('the_most_your_shop_pays_of_a_discount') }} (%)</label>
                                <input type="number" class="form-control" id="shop-percent-up-to" name="shop_percent_up_to" min="1" max="100" step="0.01" required value="{{ old('shop_percent_up_to', $standing?->terms['shop_percent_up_to']) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="discount-percent-up-to">{{ translate('the_largest_discount') }} (%)</label>
                                <input type="number" class="form-control" id="discount-percent-up-to" name="discount_percent_up_to" min="1" max="100" step="0.01" required value="{{ old('discount_percent_up_to', $standing?->terms['discount_percent_up_to']) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="agreed-until">{{ translate('until') }}</label>
                                <input type="date" class="form-control" id="agreed-until" name="until" min="{{ today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" required value="{{ old('until', $standing?->terms['until']) }}">
                            </div>
                            <div class="col-12">
                                <label class="d-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" name="agree" value="1" required>
                                    {{ translate('i_agree_that_my_shop_pays_its_part_of_the_platforms_discounts_within_these_bounds') }}
                                </label>
                                @foreach ($errors->all() as $error)
                                    <div class="text-danger fs-12">{{ $error }}</div>
                                @endforeach
                            </div>
                            <div class="col-12">
                                <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                            </div>
                        </div>
                    </form>
                    @if ($standing !== null)
                        <form action="{{ route('vendor.platform-offers.end-the-agreement') }}" method="post" class="mt-2">
                            @csrf
                            @method('delete')
                            <button type="submit" class="k-btn k-btn--secondary">{{ translate('end_this_agreement') }}</button>
                        </form>
                    @endif
                @else
                    <p class="k-text-subtle mb-0">{{ translate('only_the_account_holder_can_do_this') }}</p>
                @endif
            </div>
        </div>

        @include('partials.promotion._history-of-the-answers', ['history' => $history, 'showsTheShop' => false])
    </div>
@endsection
