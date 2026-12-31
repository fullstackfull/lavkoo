@use('App\Services\Advertising\AdEvents')
@use('App\Services\Advertising\ProductFeed')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontCountry')
@use('App\Utils\Helpers')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@extends('layouts.admin.app')

@section('title', translate('advertising'))

@php
    $names = ['meta_pixel' => [translate('Meta_Pixel'), 'facebook.svg'], 'tiktok_tag' => [translate('TikTok_Pixel'), 'tiktok.svg'], 'google_analytics' => [translate('Google_Analytics'), 'google.svg']];
    $reasons = [
        ProductFeed::KEPT_OUT => translate('never_advertised'), ProductFeed::HIDDEN => translate('hidden_from_search_engines'),
        ProductFeed::NO_PICTURE => translate('without_a_picture'), ProductFeed::NO_PRICE => translate('without_a_price'),
    ];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('advertising')" :subtitle="translate('what_the_houses_that_sell_adverts_are_told_and_what_never')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.third-party.analytics-index') }}"><x-k.icon name="chart" :size="16" />{{ translate('Marketing_Tools') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-adverts">
            <form class="k-pane k-adverts__never" action="{{ route('admin.advertising.goods') }}" method="post">
                @csrf
                <header>
                    <x-k.scene name="lock" :height="92" />
                    <div>
                        <h2>{{ translate('goods_that_are_never_advertised') }}</h2>
                        <p>{{ translate('advertisers_refuse_medicines_and_who_looks_at_one_is_nobodys_business_what_stands_here_is_named_to_nobody') }}</p>
                    </div>
                </header>
                @unless ($isSettled)
                    <p class="k-adverts__first">{{ translate('nothing_below_can_be_switched_on_until_this_is_saved_once_save_it_empty_if_you_sell_nothing_of_the_kind') }}</p>
                @endunless
                <fieldset @disabled(!$mayDecide)>
                    <legend>{{ translate('categories') }}</legend>
                    <ul class="k-adverts__tree">
                        @foreach ($tree as $main)
                            @php $below = $under->get($main->id, collect()); $ticked = $below->whereIn('id', $keptOut)->count(); @endphp
                            <li>
                                <label class="k-answer"><input type="checkbox" name="categories[]" value="{{ $main->id }}" @checked(in_array($main->id, $keptOut, true))><span>{{ $categoryNames[$main->id] ?? $main->name }}</span></label>
                                @if ($below->isNotEmpty())
                                    <details @if ($ticked) open @endif>
                                        <summary>{{ translate('only_a_part_of_it') }}@if ($ticked) <b class="k-num">{{ $ticked }}</b>@endif</summary>
                                        <div class="k-answers">
                                            @foreach ($below as $sub)
                                                <label class="k-answer"><input type="checkbox" name="categories[]" value="{{ $sub->id }}" @checked(in_array($sub->id, $keptOut, true))><span>{{ $categoryNames[$sub->id] ?? $sub->name }}</span></label>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <x-k.field :label="translate('single_products_by_their_number')" for="kept-products" :hint="translate('with_a_comma_between_them')">
                        <input class="form-control" id="kept-products" name="products" dir="ltr" inputmode="numeric" value="{{ old('products', $productsKeptOut->pluck('id')->implode(', ')) }}">
                        @error('products')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                    </x-k.field>
                    @if ($productsKeptOut->isNotEmpty())
                        <ul class="k-adverts__single">@foreach ($productsKeptOut as $product)<li><b class="k-num">{{ $product->id }}</b> {{ $product->nameForItsReader() }}</li>@endforeach</ul>
                    @endif
                </fieldset>
                @if ($mayDecide)
                    <footer><x-k.button type="submit" :variant="$isSettled ? 'secondary' : 'primary'">{{ translate('save') }}</x-k.button></footer>
                @endif
            </form>

            <div class="k-adverts__told">
                <section class="k-pane" aria-labelledby="k-adverts-sales">
                    @include('admin-views.advertising._switch', ['what' => AdEvents::SWITCH, 'isOn' => $tellsSales, 'id' => 'k-adverts-sales', 'title' => translate('tell_the_advertisers_what_is_looked_at_and_bought'), 'text' => translate('a_product_that_is_opened_one_that_goes_into_the_basket_and_an_order_with_what_it_came_to_only_of_visitors_who_may_be_measured')])
                    @include('admin-views.advertising._market-choice')
                    <ul class="k-adverts__houses">
                        @foreach ($houses as $type => $house)
                            <li>
                                <img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/' . $names[$type][1]) }}" alt="">
                                <div>
                                    <h3><bdi>{{ $names[$type][0] }}</bdi></h3>
                                    <p @class(['is-good' => $house['is_on'] && $house['has_number'] && $house['has_key']])>{{ match (true) {
                                        !$house['is_on'] || !$house['has_number'] => translate('off_in_the_marketing_tools'),
                                        $house['has_key'] => translate('hears_of_a_sale_from_the_browser_and_from_the_shop_itself'),
                                        default => translate('hears_of_a_sale_from_the_browser_only'),
                                    } }}</p>
                                </div>
                                @if (Helpers::module_permission_check('3rd_party_setup'))
                                    <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="modal" data-bs-target="#ad-key-{{ $type }}">{{ $house['has_key'] ? translate('change_its_key') : translate('give_its_key') }}</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if (array_sum($told))
                        <h3 class="k-adverts__counted">{{ translate('sales_the_shop_itself_told_in_30_days') }}</h3>
                        <x-k.figures :rows="[
                            ['label' => translate('accepted_by_them'), 'value' => number_format($told['told'])],
                            ['label' => translate('waiting'), 'value' => number_format($told['waiting'])],
                            ['label' => translate('not_taken'), 'value' => number_format($told['refused'])],
                        ]" />
                    @endif
                </section>

                <section class="k-pane" aria-labelledby="k-adverts-list">
                    @include('admin-views.advertising._switch', ['what' => ProductFeed::SWITCH, 'isOn' => $keepsAList, 'id' => 'k-adverts-list', 'title' => translate('keep_a_list_of_the_goods_for_google_and_meta'), 'text' => translate('google_merchant_and_the_catalogue_of_meta_fetch_it_from_its_address_with_the_price_the_stock_the_brand_and_the_barcode_it_is_written_anew_every_hour')])
                    @if ($keepsAList && $isSettled)
                        <ul class="k-adverts__files">
                            @foreach ($files as $file)
                                @php $state = $states[$file['name']] ?? null; $address = route('product-feed', ['name' => $file['name']]); @endphp
                                <li>
                                    <x-k.flag :market="$file['market']" />
                                    <div>
                                        <h3>{{ sideBySide([StorefrontChoice::nameOf(country: StorefrontCountry::of($file['market'])), languageNameForItsReaders(code: $file['language'], name: $languageNames[$file['language']] ?? $file['language'])]) }}</h3>
                                        <p>@if ($state){{ translate('products') }}: <b class="k-num">{{ number_format($state['goods']) }}</b></p><p><time datetime="{{ $state['at'] }}">{{ \Illuminate\Support\Carbon::parse($state['at'])->diffForHumans() }}</time>@else{{ translate('it_is_written_within_the_hour') }}@endif</p>
                                        @if ($state && $state['left_out'])
                                            <p>{{ translate('left_out') }}: {{ sideBySide(collect($state['left_out'])->map(static fn (int $count, string $reason): string => ($reasons[$reason] ?? $reason) . ' ' . number_format($count))->all()) }}</p>
                                        @endif
                                    </div>
                                    @if ($state)
                                        <div class="k-adverts__address">
                                            <input class="form-control" id="feed-{{ $file['name'] }}" readonly dir="ltr" value="{{ $address }}" aria-label="{{ translate('address') }}">
                                            <button type="button" class="k-btn k-btn--secondary" data-k-copy="#feed-{{ $file['name'] }}" data-k-copied="{{ translate('Copied') }}"><x-k.icon name="copy" :size="15" /><span>{{ translate('copy_its_address') }}</span></button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        </div>
    </div>

    @if (Helpers::module_permission_check('3rd_party_setup'))
        @foreach ($houses as $type => $house)
            <x-k.dialog id="ad-key-{{ $type }}" :title="translate('the_key_of') . ' ' . $names[$type][0]">
                <form action="{{ route('admin.advertising.key') }}" method="post" class="k-adverts__key">
                    @csrf
                    @if ($markets->isAsked(table: 'analytic_scripts'))<input type="hidden" name="{{ $markets::FIELD }}" value="{{ $market }}">@endif
                    <input type="hidden" name="type" value="{{ $type }}">
                    <p>{{ translate('with_it_the_shop_itself_tells_of_a_sale_so_that_one_paid_on_the_page_of_a_bank_is_not_lost') }}</p>
                    <x-k.field :label="translate('key')" for="ad-key-of-{{ $type }}" :hint="$house['has_key'] ? translate('a_key_is_kept_it_is_shown_to_nobody_a_new_one_takes_its_place') : translate('it_is_kept_encrypted_and_shown_to_nobody')">
                        <input class="form-control" type="password" autocomplete="off" id="ad-key-of-{{ $type }}" name="key" dir="ltr" maxlength="1000">
                    </x-k.field>
                    @if ($house['has_key'])
                        <label class="k-answer"><input type="checkbox" name="forget" value="1"><span>{{ translate('forget_the_key') }}</span></label>
                    @endif
                    <x-k.step-up id="ad-key-{{ $type }}" action="credential_change" />
                    <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                </form>
            </x-k.dialog>
        @endforeach
    @endif
@endsection
