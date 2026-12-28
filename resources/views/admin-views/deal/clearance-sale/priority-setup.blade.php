@php
    // Every choice is an order the real last pieces stand in on the shelf above it: the figure it goes by, and the figure that is written under a piece.
    $sortings = [
        'latest_created' => ['brand-sort-by-latest-created', translate('newest_first'), translate('days_since_it_was_added'), '-id', 'days'],
        'clearance_expiration_date' => ['brand-sort-by-clearance-expiration-date', translate('the_sale_that_ends_soonest_first'), translate('days_until_its_sale_ends'), 'ends', 'left'],
        'most_order' => ['brand-sort-by-most-order', translate('most_ordered_first'), translate('times_it_was_ordered'), '-orders', 'orders'],
        'reviews_count' => ['brand-sort-by-review-count', translate('most_reviewed_first'), translate('reviews_it_has'), '-reviews', 'reviews'],
        'rating' => ['brand-average-ratings', translate('best_rated_first'), translate('its_rating'), '-rating', 'rating'],
        'a_to_z' => ['brand-alphabetic-order-reverse-asc', translate('by_name_from_first_to_last_letter'), translate('first_letter_of_its_name'), 'name', null],
        'z_to_a' => ['brand-alphabetic-order-reverse-desc', translate('by_name_from_last_to_first_letter'), translate('first_letter_of_its_name'), '-name', null],
    ];
    $isOwn = isset($stockClearancePriority['custom_sorting_status']) && $stockClearancePriority['custom_sorting_status'] == 1;
    $chosenOrder = $stockClearancePriority['sort_by'] ?? 'latest_created';
    $whatIsSoldOut = $stockClearancePriority['out_of_stock_product'] ?? 'desc';
    $whatIsClosed = $stockClearancePriority['temporary_close_sorting'] ?? 'desc';
    $waysOfTheSoldOut = ['desc' => ['stock-out-products', translate('at_the_end')], 'hide' => ['remove-stock-out-products', translate('not_shown')], 'default' => ['stock-none', translate('in_their_place')]];
    $waysOfTheClosed = ['desc' => ['time-off', translate('at_the_end')], 'hide' => ['time-off-for-remove-product', translate('not_shown')], 'default' => ['time-none', translate('in_their_place')]];
    $line = array_map(intval(...), $stockClearanceVendors);
    $shops = collect($availableVendors)->map(fn ($shop): array => [
        'id' => (int) ($shop['id'] ?? 0),
        'name' => $shop === null ? getInHouseShopConfig(key: 'name') : $shop['name'],
        'picture' => getStorageImages(path: $shop === null ? getInHouseShopConfig(key: 'image_full_url') : $shop->image_full_url, type: 'shop'),
    ])->unique('id');
    [$inTheLine, $besideIt] = $shops->partition(fn (array $shop): bool => in_array($shop['id'], $line, true));
    $inTheLine = $inTheLine->sortBy(fn (array $shop): int => (int) array_search($shop['id'], $line, true));
@endphp
@extends('layouts.admin.app')

@section('title', translate('order_of_the_last_pieces'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('order_of_the_last_pieces')" :subtitle="translate('which_piece_a_customer_meets_first')" />

        @include('admin-views.deal.clearance-sale.partials.clearance-sale-inline-menu')

        <form action="{{ route('admin.deal.clearance-sale.priority-setup-config', ['type' => 'stock_clearance_product_list_priority']) }}" method="post" class="k-ahead clearance-order" data-k-ahead>
            @csrf
            @if ($pieces->isEmpty())
                <div class="k-ahead__bare">
                    <div class="k-board" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
                    <h2>{{ translate('no_last_piece_stands_on_this_shelf_yet') }}</h2>
                    <p>{{ translate('the_shelf_fills_with_the_products_of_the_clearance') }}</p>
                    <a class="k-btn k-btn--secondary" href="{{ route('admin.deal.clearance-sale.index') }}"><x-k.icon name="plus" :size="16" /> {{ translate('add_product') }}</a>
                </div>
            @else
                <figure class="k-ahead__shelf">
                    <ol data-k-ahead-shelf>
                        @foreach ($pieces as ['product' => $product, 'is' => $is])
                            <li @class(['k-ahead__piece', 'is-sold-out' => $is['soldOut'], 'is-closed' => $is['closed']]) data-k-piece="{{ json_encode($is) }}" title="{{ $is['name'] }}">
                                <span class="k-ahead__label">{{ $is['soldOut'] ? translate('sold_out') : ($is['closed'] ? translate('shop_closed') : '') }}</span>
                                <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                                <b class="k-num" data-k-piece-says>{{ $is['days'] }}</b>
                                <span class="k-ahead__name" dir="auto">{{ $is['name'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="k-ahead__none" data-k-ahead-none hidden>{{ translate('every_piece_is_hidden_by_these_rules') }}</p>
                    <figcaption>
                        <span><x-k.icon name="chevron-start" :size="15" /> {{ translate('the_customer_meets_this_side_first') }}</span>
                        <span data-k-ahead-figure>{{ translate('days_since_it_was_added') }}</span>
                        <span data-k-ahead-more hidden>{{ translate('pieces_that_stand_behind_these') }}: <b class="k-num"></b></span>
                    </figcaption>
                </figure>
            @endif

            <div class="k-ahead__whose">
                <div>
                    <label class="switcher"><input type="checkbox" class="switcher_input switcher-input-js" id="clearance-default-sorting" data-parent-class="clearance-order" data-from="default-sorting" {{ $isOwn ? '' : 'checked' }}><span class="switcher_control"></span></label>
                    <label for="clearance-default-sorting"><b>{{ translate('the_order_of_the_house') }}</b><small>{{ translate('currently_sorting_this_section_based_on_latest_add') }}</small></label>
                </div>
                <div>
                    <label class="switcher"><input type="checkbox" class="switcher_input switcher-input-js" id="clearance-custom-sorting" name="custom_sorting_status" value="1" data-parent-class="clearance-order" data-from="custom-sorting" {{ $isOwn ? 'checked' : '' }}><span class="switcher_control"></span></label>
                    <label for="clearance-custom-sorting"><b>{{ translate('an_order_of_your_own') }}</b><small>{{ translate('the_shelf_above_follows_every_choice') }}</small></label>
                </div>
            </div>

            <div class="custom-sorting-radio-list {{ $isOwn ? '' : 'd--none' }}">
                <div class="k-ahead__own">
                    <fieldset class="k-ahead__first">
                        <legend>{{ translate('what_stands_first') }}</legend>
                        @foreach ($sortings as $sorting => [$id, $name, $figure, $by, $says])
                            <label for="{{ $id }}"><input type="radio" class="form-check-input radio--input" name="sort_by" value="{{ $sorting }}" id="{{ $id }}" data-k-by="{{ $by }}" data-k-says="{{ $says }}" data-k-figure="{{ $figure }}" {{ $chosenOrder == $sorting ? 'checked' : '' }}><span>{{ $name }}</span></label>
                        @endforeach
                    </fieldset>

                    <div class="k-ahead__rest">
                        <fieldset>
                            <legend>{{ translate('products_that_are_sold_out') }}</legend>
                            <div class="k-ahead__ways">
                                @foreach ($waysOfTheSoldOut as $way => [$id, $name])
                                    <label for="{{ $id }}"><input type="radio" name="out_of_stock_product" value="{{ $way }}" id="{{ $id }}" {{ $whatIsSoldOut == $way ? 'checked' : '' }}><span>{{ $name }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend>{{ translate('products_of_shops_that_are_closed_for_now') }}</legend>
                            <div class="k-ahead__ways">
                                @foreach ($waysOfTheClosed as $way => [$id, $name])
                                    <label for="{{ $id }}"><input type="radio" name="temporary_close_sorting" value="{{ $way }}" id="{{ $id }}" {{ $whatIsClosed == $way ? 'checked' : '' }}><span>{{ $name }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>

                    <section class="k-ahead__shops" data-k-queue>
                        <h2>{{ translate('the_line_of_the_shops') }}</h2>
                        <p>{{ translate('the_pieces_of_the_first_shop_come_first_whatever_was_chosen_above_and_shops_outside_the_line_follow') }}</p>
                        <div>
                            <ol data-k-queue-line data-k-empty="{{ translate('no_shop_goes_before_another') }}">
                                @foreach ($inTheLine as $shop)
                                    @include('admin-views.deal.clearance-sale.partials._shop-in-the-line', ['shop' => $shop, 'stands' => true])
                                @endforeach
                            </ol>
                            <div class="k-ahead__beside">
                                <label class="k-search">
                                    <x-k.icon name="search" :size="16" />
                                    <input type="search" class="k-input" autocomplete="off" data-k-queue-search placeholder="{{ translate('Type_shop_name') }}" aria-label="{{ translate('Type_shop_name') }}">
                                </label>
                                <ul data-k-queue-beside data-k-empty="{{ translate('every_shop_with_a_clearance_stands_in_the_line') }}">
                                    @foreach ($besideIt as $shop)
                                        @include('admin-views.deal.clearance-sale.partials._shop-in-the-line', ['shop' => $shop, 'stands' => false])
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <footer class="k-ahead__end">
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
            </footer>
        </form>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
