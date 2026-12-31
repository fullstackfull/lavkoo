@extends('layouts.admin.app')

@section('title', translate('agreements_of_the_shops'))

@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\PlatformOffer')

@section('content')
    @php
        $isWaiting = static fn (array $offer): bool => $offer['shops']->contains(static fn (array $shop): bool => $shop['offer']->state === PlatformOffer::WAITING);
        $inOrder = $offers->sortByDesc($isWaiting)->values();
    @endphp
    <x-k.area name="campaigns" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('agreements_of_the_shops')" :subtitle="translate('the_platform_pays_until_each_shop_agrees_in_its_own_panel')">
            <x-slot:actions>
                <x-k.button variant="secondary" :href="route('admin.coupon.add')">{{ translate('coupon_list') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @forelse ($inOrder as $offer)
            @include('admin-views.coupon.partials._offer-to-the-shops', ['onStage' => $loop->first])
        @empty
            <section class="k-pane k-night k-stage k-pact k-pact--none">
                @include('admin-views.coupon.partials._rings', ['shop' => 0, 'linked' => false])
                <div>
                    <h2>{{ translate('no_offer_asks_a_shop_to_pay') }}</h2>
                    <p>{{ translate('make_a_coupon_that_the_platform_and_the_shop_pay_together_and_the_answer_of_the_shop_stands_here') }}</p>
                    <x-k.button variant="primary" icon="plus" :href="route('admin.coupon.add') . '#new'">{{ translate('new_coupon') }}</x-k.button>
                </div>
            </section>
        @endforelse

        @if ($standing->isNotEmpty())
            <section class="k-pact__always">
                <h2>{{ translate('shops_that_agreed_beforehand') }}</h2>
                <ul class="k-pact__shops">
                    @foreach ($standing as $agreement)
                        <li>
                            @include('admin-views.coupon.partials._rings', ['shop' => $agreement->terms['shop_percent_up_to'], 'linked' => true])
                            <div>
                                <h3><bdi>{{ $agreement->seller?->shop?->name }}</bdi></h3>
                                <p>{{ translate('it_pays_up_to') }} <b class="k-num">{{ percentInFigures(figure: $agreement->terms['shop_percent_up_to']) }}</b> {{ RuleWords::within(translate('of_any_discount_that_is_not_larger_than')) }} <b class="k-num">{{ percentInFigures(figure: $agreement->terms['discount_percent_up_to']) }}</b> {{ RuleWords::within(translate('until')) }} {{ dateForItsReaders(date: $agreement->terms['until'], format: 'j M Y') }}</p>
                                <small><bdi>{{ $agreement->decided_by_name }}</bdi>{{ isReadFromTheRight() ? '،' : ',' }} {{ dateForItsReaders(date: $agreement->created_at, format: 'j M Y, H:i') }}</small>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($history !== null && $history->total() > 0)
            @include('admin-views.coupon.partials._what-the-shops-answered')
        @endif
    </div>
@endsection
