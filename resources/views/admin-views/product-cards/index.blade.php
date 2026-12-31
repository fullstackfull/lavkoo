@extends('layouts.admin.app')

@use('App\Services\ProductCards\CardsInThePanel')

@section('title', translate('one_product_of_several_sellers'))

@section('content')
    <x-k.area name="cards" />
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('one_product_of_several_sellers')" :subtitle="translate('customers_see_the_article_once_and_choose_the_seller')">
            <x-slot:actions>
                <form method="post" action="{{ route('admin.product-cards.look-for') }}">@csrf<x-k.button type="submit" icon="barcode">{{ translate('look_for_equal_barcodes_now') }}</x-k.button></form>
                <x-k.button variant="primary" icon="link" data-bs-toggle="modal" data-bs-target="#propose-two">{{ translate('join_two_products') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if (!$areOn)
            <div class="k-pane mb-3">
                <h2>{{ translate('customers_see_every_offer_as_a_product_of_its_own') }}</h2>
                <p>{{ translate('you_can_join_products_now_and_switch_it_on_later') }}</p>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.settings.features.index') }}">{{ translate('switch_it_on') }}</a>
            </div>
        @endif

        @include('admin-views.product-cards.partials._order')

        <x-k.data-view class="k-twins" :searchable="$part === CardsInThePanel::CARDS" :search-placeholder="translate('name_or_barcode')" :search-value="$words">
            <x-slot:quick>
                @foreach ([CardsInThePanel::WAITING => translate('wait_for_your_decision'), CardsInThePanel::CARDS => translate('joined_products'), CardsInThePanel::REFUSED => translate('kept_apart')] as $key => $name)
                    <a class="k-quick" href="{{ route('admin.product-cards.index', ['part' => $key]) }}" @if ($part === $key) aria-current="true" @endif>{{ $name }}@if ($counts[$key]) <span class="k-num">{{ number_format($counts[$key]) }}</span>@endif</a>
                @endforeach
            </x-slot:quick>

            @forelse ($rows as $row)
                @include($part === CardsInThePanel::CARDS ? 'admin-views.product-cards.partials._card' : 'admin-views.product-cards.partials._pair')
            @empty
                <x-k.empty scene="bottle_empty" :title="$words !== '' ? translate('nothing_by_this_name') : ['waiting' => translate('nothing_waits_for_your_decision'), 'cards' => translate('no_products_are_joined_yet'), 'refused' => translate('nothing_was_kept_apart')][$part]"
                           :text="$part === CardsInThePanel::WAITING ? translate('products_of_one_barcode_and_one_brand_come_here_by_themselves') : null" />
            @endforelse

            @if ($rows->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $rows->firstItem() }}–{{ $rows->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($rows->total()) }}</span></span>
                    <div>{!! $rows->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    <x-k.dialog id="propose-two" :title="translate('join_two_products')" :lead="translate('you_see_them_side_by_side_before_they_are_joined')">
        <form method="post" action="{{ route('admin.product-cards.propose') }}">
            @csrf
            <div class="modal-body k-twins__two">
                @foreach (['product_id' => translate('the_first_product'), 'with_product_id' => translate('the_same_at_another_seller')] as $field => $name)
                    <x-k.field :label="$name" required>
                        <x-k.pick :url="route('admin.product-cards.find')" :says="translate('write_a_name_or_a_number')" only><input type="hidden" name="{{ $field }}"></x-k.pick>
                    </x-k.field>
                @endforeach
            </div>
            <div class="modal-footer"><x-k.button type="submit" variant="primary">{{ translate('look_at_them') }}</x-k.button></div>
        </form>
    </x-k.dialog>
@endsection
