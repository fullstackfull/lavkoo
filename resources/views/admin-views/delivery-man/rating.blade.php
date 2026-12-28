@extends('layouts.admin.app')

@section('title', translate('what_customers_say_of_the_rider') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $here = ['id' => $deliveryMan['id']];
        $asked = array_filter(['searchValue' => requestString('searchValue'), 'from_date' => requestString('from_date'), 'to_date' => requestString('to_date'), 'rating' => requestString('rating')]);
        $stars = [5 => $five, 4 => $four, 3 => $three, 2 => $two, 1 => $one];
    @endphp
    <x-k.area name="team" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('their_file')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')" />

        <div class="k-riders-file">
            @include('admin-views.delivery-man.partials._pass')
            <div class="k-riders-file__page">
                @include('admin-views.delivery-man.pages-inline-menu')

                @if ($total === 0 && !$asked)
                    <x-k.empty scene="star" :title="translate('nobody_rated_this_rider_yet')" :text="translate('a_customer_can_rate_the_rider_once_the_order_is_delivered')" />
                @else
                    <section class="k-liked-by">
                        <div class="k-liked-by__all">
                            <strong class="k-num">{{ number_format((float) $averageRating, 1, '.', ' ') }}</strong>
                            <span class="k-stars" style="--k-part:{{ round((float) $averageRating / 5 * 100, 1) }}%" role="img" aria-label="{{ translate('out_of_five_stars') }}: {{ number_format((float) $averageRating, 1, '.', ' ') }}"></span>
                            <p>{{ translate('reviews') }}: <span class="k-num">{{ $total }}</span></p>
                        </div>
                        <ul>
                            @foreach ($stars as $star => $count)
                                <li>
                                    <a href="{{ route('admin.delivery-man.rating', $here + (request('rating') == $star ? array_diff_key($asked, ['rating' => null]) : ['rating' => $star] + $asked)) }}" @if (request('rating') == $star) aria-current="true" @endif>
                                        <span class="k-stars" style="--k-part:{{ $star * 20 }}%" role="img" aria-label="{{ translate('stars') }}: {{ $star }}"></span>
                                        <i aria-hidden="true" style="--k-share:{{ $total == 0 ? 0 : round($count / $total, 3) }}"></i>
                                        <b class="k-num">{{ $count }}</b>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <form action="{{ url()->current() }}" method="GET" class="k-liked-by__ask">
                            <div class="k-search">
                                <x-k.icon name="search" :size="15" />
                                <input id="datatableSearch_" type="search" name="searchValue" class="k-input" placeholder="{{ translate('search_by_Order_ID') }}" aria-label="{{ translate('search_by_Order_ID') }}" value="{{ requestString('searchValue') }}">
                            </div>
                            <div class="k-liked-by__days">
                                <label class="k-day"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from_date" id="from_date" value="{{ requestString('from_date') }}"></label>
                                <label class="k-day"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to_date" id="to_date" value="{{ requestString('to_date') }}"></label>
                            </div>
                            @if (requestString('rating') !== '')<input type="hidden" name="rating" value="{{ requestString('rating') }}">@endif
                            <button id="filter" type="submit" class="k-btn k-btn--secondary filter">{{ translate('show') }}</button>
                            @if ($asked)<a class="k-btn k-btn--ghost" href="{{ url()->current() }}">{{ translate('reset') }}</a>@endif
                        </form>
                    </section>

                    @if (count($reviews) === 0)
                        <x-k.empty scene="search_none" :title="translate('no_review_found')" :text="translate('no_customer_said_anything_that_fits')" />
                    @else
                        <ol class="k-words-of">
                            @foreach ($reviews as $review)
                                @php
                                    $customer = $review->customer;
                                    $customerName = $customer ? trim($customer['f_name'] . ' ' . $customer['l_name']) : translate('Customer_not_found!');
                                    $said = trim((string) $review['comment']);
                                @endphp
                                <li @class(['is-low' => $review->rating <= 2])>
                                    <span class="k-stars" style="--k-part:{{ $review->rating * 20 }}%" role="img" aria-label="{{ translate('stars') }}: {{ $review->rating }}"></span>
                                    <blockquote dir="auto">
                                        @if ($said === '')
                                            <span class="is-none">{{ translate('left_stars_and_no_words') }}</span>
                                        @elseif (mb_strlen($said) > 200)
                                            {{ mb_substr($said, 0, 200) }}<span id="show-more-{{ $review->id }}" data-id="{{ $review->id }}" class="toggle-more">... <a href="javascript:void(0)">{{ translate('show_more') }}</a></span><span id="show-more-content-{{ $review->id }}" class="show-more-content">{{ mb_substr($said, 200) }} <span id="show-less-{{ $review->id }}" data-id="{{ $review->id }}" class="toggle-less"><a href="javascript:void(0)">{{ translate('show_less') }}</a></span></span>
                                        @else
                                            {{ $said }}
                                        @endif
                                    </blockquote>
                                    <footer>
                                        <x-k.avatar :name="$customerName" :src="$customer?->image ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" />
                                        <span>
                                            @if ($customer)<a dir="auto" href="{{ route('admin.customer.view', [$review['customer_id']]) }}">{{ $customerName }}</a>@else<b>{{ $customerName }}</b>@endif
                                            <small>
                                                <time datetime="{{ $review['updated_at'] }}">{{ dateForItsReaders($review['updated_at'], 'j F Y') }}</time>
                                                @if ($review->order_id)<a href="{{ route('admin.orders.details', ['id' => $review->order_id]) }}">{{ translate('order_no') }} <span class="k-num">{{ $review->order_id }}</span></a>@endif
                                            </small>
                                        </span>
                                    </footer>
                                </li>
                            @endforeach
                        </ol>
                        @if ($reviews->hasPages())
                            <div class="k-pager">
                                <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $reviews->firstItem() }}–{{ $reviews->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $reviews->total() }}</span></span>
                                <div>{!! $reviews->appends($asked)->links() !!}</div>
                            </div>
                        @endif
                    @endif
                @endif
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deliveryman.js') }}"></script>
@endpush
