@extends('layouts.vendor.app')

@use('App\Models\ProductCardRequest')
@use('App\Services\ProductCards\WordsOfTheCards')

@section('title', translate('products_others_sell_too'))

@section('content')
    <x-k.area name="cards" />
    @php($mayChange = app(\App\Services\Marketplace\OpenDoors::class)->may('products.manage'))
    <div class="content container-fluid">
        <x-k.page-header :title="translate('products_others_sell_too')" :subtitle="translate('where_several_sellers_have_an_article_customers_see_it_once_and_choose_the_seller')">
            @if ($mayChange)
                <x-slot:actions><x-k.button variant="primary" icon="plus" :href="route('vendor.products.cards.find')">{{ translate('i_sell_this_too') }}</x-k.button></x-slot:actions>
            @endif
        </x-k.page-header>

        <section class="k-pane k-offer-rule" aria-labelledby="k-offer-rule-name">
            <div class="k-offer-rule__said"><h2 id="k-offer-rule-name">{{ translate('which_offer_stands_first') }}</h2><p>{{ translate('no_seller_can_pay_for_a_place') }}</p></div>
            <ol class="k-offer-rule__steps">
                <li><b>{{ translate('it_can_be_bought_now') }}</b><small>{{ translate('in_stock_the_shop_is_open_and_it_is_sold_in_the_country_of_the_customer') }}</small></li>
                @foreach ($rule as $what)<li><b>{{ WordsOfTheCards::rule(what: $what) }}</b><small>{{ WordsOfTheCards::meaningOf(what: $what) }}</small></li>@endforeach
            </ol>
        </section>

        <x-k.pane class="k-twins mb-3" :title="translate('your_offers_beside_those_of_others')">
            @forelse ($offers as $offer)
                @php($stands = $standing[$offer->id])
                <article class="k-stands">
                    <img src="{{ getStorageImages(path: $offer->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="54" height="64" loading="lazy">
                    <div>
                        <h3 dir="auto">{{ $offer->product?->nameForItsReader() }}</h3>
                        <p><x-k.badge :tone="$stands['place'] === 1 ? 'success' : 'neutral'">{{ $stands['place'] === null ? translate('not_shown') : strtr(translate('place_:place_of_:sellers'), [':place' => $stands['place'], ':sellers' => $stands['sellers']]) }}</x-k.badge> {{ WordsOfTheCards::why(reason: $stands['why']) }}</p>
                    </div>
                    @if ($mayChange)
                        <x-k.button size="sm" variant="ghost" data-toggle="modal" data-target="#leave-{{ $offer->id }}">{{ translate('leave_the_card') }}</x-k.button>
                        <x-k.dialog :id="'leave-' . $offer->id" size="narrow" :title="translate('leave_the_card')" :of="$offer->product?->nameForItsReader()" :lead="translate('customers_see_your_product_as_a_product_of_its_own_again_nothing_is_lost')">
                            <form method="post" action="{{ route('vendor.products.cards.leave', ['id' => $offer->id]) }}">@csrf<div class="modal-footer"><x-k.button type="submit" variant="primary">{{ translate('leave_the_card') }}</x-k.button></div></form>
                        </x-k.dialog>
                    @endif
                </article>
            @empty
                <x-k.empty scene="bottle_empty" :title="translate('none_of_your_products_stands_beside_another_yet')" :text="translate('say_which_of_your_products_others_sell_too')" />
            @endforelse
            @if ($offers->hasPages())<div class="mt-3">{!! $offers->links() !!}</div>@endif
        </x-k.pane>

        @if ($requests->isNotEmpty())
            <x-k.pane class="k-twins" :title="translate('what_you_asked_for')">
                @foreach ($requests as $asked)
                    <article class="k-stands">
                        <img src="{{ getStorageImages(path: $asked->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="54" height="64" loading="lazy">
                        <div>
                            <h3 dir="auto">{{ $asked->product?->nameForItsReader() ?? translate('Product_has_been_deleted') }}</h3>
                            <p><x-k.badge :tone="[ProductCardRequest::JOINED => 'success', ProductCardRequest::REFUSED => 'danger'][$asked->status] ?? 'neutral'">{{ WordsOfTheCards::step(status: $asked->status) }}</x-k.badge>
                                {{ translate('the_same_as') }} <span dir="auto">{{ $asked->withProduct?->nameForItsReader() ?? translate('Product_has_been_deleted') }}</span></p>
                            @if ($asked->reason)<p>{{ translate('reason') }}: <span dir="auto">{{ $asked->reason }}</span></p>@endif
                        </div>
                        @if ($mayChange && $asked->status === ProductCardRequest::WAITING)
                            <form method="post" action="{{ route('vendor.products.cards.withdraw', ['id' => $asked->id]) }}">@csrf<x-k.button type="submit" size="sm" variant="ghost">{{ translate('take_it_back') }}</x-k.button></form>
                        @endif
                    </article>
                @endforeach
            </x-k.pane>
        @endif
    </div>
@endsection
