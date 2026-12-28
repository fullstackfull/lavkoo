@php
    // Every choice is an order the seven bottles of the shelf can stand in, so the shelf shows what the words mean.
    $sortings = [
        'latest_created' => ['brand-sort-by-latest-created', translate('newest_first'), translate('days_since_it_was_added'), 'days'],
        'clearance_expiration_date' => ['brand-sort-by-clearance-expiration-date', translate('the_sale_that_ends_soonest_first'), translate('days_until_its_sale_ends'), 'ends'],
        'most_order' => ['brand-sort-by-most-order', translate('most_ordered_first'), translate('times_it_was_ordered'), '-orders'],
        'reviews_count' => ['brand-sort-by-review-count', translate('most_reviewed_first'), translate('reviews_it_has'), '-reviews'],
        'rating' => ['brand-average-ratings', translate('best_rated_first'), translate('its_rating'), '-rating'],
        'a_to_z' => ['brand-alphabetic-order-reverse-asc', translate('by_name_from_first_to_last_letter'), translate('first_letter_of_its_name'), 'name'],
        'z_to_a' => ['brand-alphabetic-order-reverse-desc', translate('by_name_from_last_to_first_letter'), translate('first_letter_of_its_name'), '-name'],
    ];
    $pieces = [
        ['days' => 2, 'ends' => 9, 'orders' => 14, 'reviews' => 6, 'rating' => 4.2, 'name' => 'C'],
        ['days' => 5, 'ends' => 3, 'orders' => 61, 'reviews' => 22, 'rating' => 4.6, 'name' => 'F'],
        ['days' => 9, 'ends' => 12, 'orders' => 38, 'reviews' => 31, 'rating' => 3.9, 'name' => 'A', 'soldOut' => true],
        ['days' => 14, 'ends' => 6, 'orders' => 27, 'reviews' => 9, 'rating' => 4.9, 'name' => 'G'],
        ['days' => 21, 'ends' => 1, 'orders' => 80, 'reviews' => 45, 'rating' => 4.4, 'name' => 'B', 'closed' => true],
        ['days' => 30, 'ends' => 20, 'orders' => 9, 'reviews' => 3, 'rating' => 5, 'name' => 'E'],
        ['days' => 44, 'ends' => 15, 'orders' => 52, 'reviews' => 17, 'rating' => 4.7, 'name' => 'D'],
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

@section('title', translate('priority_setup'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('clearance_sale')" :subtitle="translate('which_piece_a_customer_meets_first')" />

        @include('admin-views.deal.clearance-sale.partials.clearance-sale-inline-menu')

        <form action="{{ route('admin.deal.clearance-sale.priority-setup-config', ['type' => 'stock_clearance_product_list_priority']) }}" method="post" class="k-ahead clearance-order" data-k-ahead>
            @csrf
            <figure class="k-ahead__shelf" aria-hidden="true">
                <ol data-k-ahead-shelf>
                    @foreach ($pieces as $piece)
                        <li @class(['k-ahead__piece', 'is-sold-out' => isset($piece['soldOut']), 'is-closed' => isset($piece['closed'])]) data-k-piece='@json($piece)'>
                            <span class="k-ahead__label">
                                @if (isset($piece['soldOut'])) {{ translate('sold_out') }} @elseif (isset($piece['closed'])) {{ translate('shop_closed') }} @endif
                            </span>
                            <svg viewBox="0 0 48 78" width="48" height="78"><path class="k-ahead__cap" d="M17 2h14v13H17z"/><path class="k-ahead__glass" d="M19 15h10v5c9 3 14 9 14 18v28a10 10 0 0 1-10 10H15A10 10 0 0 1 5 66V38c0-9 5-15 14-18z"/><path class="k-ahead__fill" d="M8.500 46h31v20a6.500 6.500 0 0 1-6.500 6.500H15A6.500 6.500 0 0 1 8.500 66z"/></svg>
                            <b class="k-num" data-k-piece-says>{{ $piece['days'] }}</b>
                        </li>
                    @endforeach
                </ol>
                <figcaption>
                    <span><x-k.icon name="chevron-start" :size="15" /> {{ translate('the_customer_meets_this_side_first') }}</span>
                    <span data-k-ahead-figure>{{ translate('days_since_it_was_added') }}</span>
                </figcaption>
            </figure>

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
                        @foreach ($sortings as $sorting => [$id, $name, $figure, $by])
                            <label for="{{ $id }}"><input type="radio" class="form-check-input radio--input" name="sort_by" value="{{ $sorting }}" id="{{ $id }}" data-k-by="{{ $by }}" data-k-figure="{{ $figure }}" {{ $chosenOrder == $sorting ? 'checked' : '' }}><span>{{ $name }}</span></label>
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
