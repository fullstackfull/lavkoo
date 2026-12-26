@extends('layouts.admin.app')

@section('title', translate('agreements_of_the_shops'))

@use('App\Services\DiscountShares\PlatformOffer')

@php($toneOfState = [PlatformOffer::WAITING => 'warning', PlatformOffer::AGREED => 'success', PlatformOffer::AGREED_BEFOREHAND => 'success', PlatformOffer::REFUSED => 'neutral'])

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('agreements_of_the_shops')" :subtitle="translate('the_platform_pays_until_each_shop_agrees_in_its_own_panel')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.coupon.add') }}">{{ translate('coupon_list') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-card mb-3">
            <div class="k-card__head"><h3 class="k-card__title">{{ translate('answers_of_the_shops') }}</h3></div>
            <div class="k-table-wrap">
                <table class="k-table">
                    <thead>
                    <tr>
                        <th>{{ translate('offers') }}</th>
                        <th>{{ translate('what_the_shop_is_asked_to_pay') }}</th>
                        <th>{{ translate('answers_of_the_shops') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($offers as $offer)
                        <tr>
                            <td>@include('partials.promotion._terms-of-an-offer', ['terms' => $offer['terms'], 'coupon' => $offer['coupon']])</td>
                            <td>
                                <strong><span class="k-num">{{ $offer['terms']->shopPercent }}%</span> {{ translate('of_the_discount') }}</strong>
                                @if ($offer['terms']->theShopsPartOfAHundred() !== null)
                                    <div class="k-text-subtle">{{ translate('of_every_100_sold') }}: <span class="k-num">{{ $offer['terms']->theShopsPartOfAHundred() }}</span></div>
                                @endif
                            </td>
                            <td>
                                @foreach ($offer['shops'] as $shop)
                                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                        <span>{{ $shop['seller']->shop?->name ?? $shop['seller']->f_name }}</span>
                                        <x-k.badge :tone="$toneOfState[$shop['offer']->state]">{{ translate('offer_' . $shop['offer']->state) }}</x-k.badge>
                                        @if ($shop['offer']->decision !== null)
                                            <span class="k-text-subtle">{{ $shop['offer']->decision->decided_by_name }} · {{ translate('through_' . $shop['offer']->decision->decided_through) }} · <span class="k-num">{{ $shop['offer']->decision->created_at?->format('Y-m-d H:i') }}</span></span>
                                        @endif
                                    </div>
                                @endforeach
                                @if ($offer['to_all_shops'])
                                    <div class="k-text-subtle">{{ translate('the_platform_pays_for_every_shop_that_is_not_named_here') }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($offers->isEmpty())
                    <x-k.empty icon="check" :title="translate('no_offer_asks_a_shop_to_pay')" />
                @endif
            </div>
        </div>

        @if ($standing->isNotEmpty())
            <div class="k-card mb-3">
                <div class="k-card__head"><h3 class="k-card__title">{{ translate('offer_agreed_beforehand') }}</h3></div>
                <div class="k-table-wrap">
                    <table class="k-table">
                        <thead>
                        <tr>
                            <th>{{ translate('shop') }}</th>
                            <th>{{ translate('the_most_the_shop_pays_of_a_discount') }}</th>
                            <th>{{ translate('the_largest_discount') }}</th>
                            <th>{{ translate('until') }}</th>
                            <th>{{ translate('decided_by') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($standing as $agreement)
                            <tr>
                                <td>{{ $agreement->seller?->shop?->name }}</td>
                                <td><span class="k-num">{{ $agreement->terms['shop_percent_up_to'] }}%</span></td>
                                <td><span class="k-num">{{ $agreement->terms['discount_percent_up_to'] }}%</span></td>
                                <td><span class="k-num">{{ $agreement->terms['until'] }}</span></td>
                                <td>{{ $agreement->decided_by_name }} · <span class="k-num">{{ $agreement->created_at?->format('Y-m-d H:i') }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($history !== null)
            @include('partials.promotion._history-of-the-answers', ['history' => $history, 'showsTheShop' => true])
        @endif
    </div>
@endsection
