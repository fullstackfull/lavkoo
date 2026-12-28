@extends('layouts.vendor.app')

@section('title', translate('what_customers_say_of_the_rider') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $asked = array_filter(['search' => $searchValue, 'from_date' => $filters['from'], 'to_date' => $filters['to'], 'rating' => $filters['rating']]);
        $here = ['id' => $deliveryMan['id']];
        $most = max(1, $one, $two, $three, $four, $five);
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        @include('vendor-views.delivery-man.partials._file')

        @if ($total === 0 && !$asked)
            <x-k.empty scene="star" :title="translate('nobody_rated_this_rider_yet')" :text="translate('a_customer_can_rate_the_rider_once_the_order_is_delivered')" />
        @else
            <div class="k-heard">
                <aside class="k-heard__stars">
                    <p class="k-heard__all"><strong class="k-num">{{number_format((float) $averageRatting, 1, '.', ' ')}}</strong><span>{{ translate('out_of_five_stars') }}</span></p>
                    <ol>
                        @foreach ([5 => $five, 4 => $four, 3 => $three, 2 => $two, 1 => $one] as $star => $count)
                            <li>
                                <a href="{{ route('vendor.delivery-man.rating', $here + ($filters['rating'] == $star ? array_diff_key($asked, ['rating' => null]) : ['rating' => $star] + $asked)) }}" @if ($filters['rating'] == $star) aria-current="true" @endif aria-label="{{ translate('stars') }}: {{ $star }}, {{ translate('reviews') }}: {{ $count }}">
                                    <b class="k-num">{{ $count }}</b>
                                    <i style="--k-light:{{ round($count / $most * 100, 1) }}%"></i>
                                    <span class="k-num">{{ $star }}</span><x-k.icon name="star" :size="13" />
                                </a>
                            </li>
                        @endforeach
                    </ol>
                    <form action="{{ url()->current() }}" method="GET">
                        <div class="k-search"><x-k.icon name="search" :size="15" /><input type="search" name="search" class="k-input" value="{{ $searchValue }}" placeholder="{{ translate('search_by_Order_ID') }}" aria-label="{{ translate('search_by_Order_ID') }}"></div>
                        <div class="k-heard__days">
                            <label class="k-day"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from_date" id="from_date" value="{{ $filters['from'] }}"></label>
                            <label class="k-day"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to_date" id="to_date" value="{{ $filters['to'] }}"></label>
                        </div>
                        @if ($filters['rating'])<input type="hidden" name="rating" value="{{ $filters['rating'] }}">@endif
                        <button type="submit" class="k-btn k-btn--secondary">{{ translate('show') }}</button>
                        @if ($asked)<a class="k-btn k-btn--ghost" href="{{ url()->current() }}">{{ translate('reset') }}</a>@endif
                    </form>
                </aside>

                <section class="k-heard__words" aria-label="{{ translate('reviews') }}">
                    @forelse ($reviews as $review)
                        @php
                            $customer = $review->customer;
                            $customerName = $customer ? trim($customer['f_name'] . ' ' . $customer['l_name']) : translate('Customer_not_found!');
                            $said = trim((string) $review['comment']);
                        @endphp
                        <article @class(['is-low' => $review->rating <= 2])>
                            <span class="k-stars" style="--k-part:{{ $review->rating * 20 }}%" role="img" aria-label="{{ translate('stars') }}: {{ $review->rating }}"></span>
                            <blockquote>@if ($said === '')<span class="is-none">{{ translate('left_stars_and_no_words') }}</span>@else<bdi>{{ $said }}</bdi>@endif</blockquote>
                            <footer>
                                <x-k.avatar :name="$customerName" :src="$customer?->image ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" />
                                <b dir="auto">{{ $customerName }}</b>
                                <time datetime="{{ $review['updated_at'] }}">{{ dateForItsReaders($review['updated_at'], 'j F Y') }}</time>
                                @if ($review->order_id)<a href="{{ route('vendor.orders.details', $review['order_id']) }}">{{ translate('order_no') }} <span class="k-num">{{ $review['order_id'] }}</span></a>@endif
                            </footer>
                        </article>
                    @empty
                        <x-k.empty scene="search_none" :title="translate('no_review_found')" :text="translate('no_customer_said_anything_that_fits')" />
                    @endforelse
                    @if ($reviews->hasPages())
                        <div class="k-pager">
                            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $reviews->firstItem() }}–{{ $reviews->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $reviews->total() }}</span></span>
                            <div>{!! $reviews->appends($asked)->links() !!}</div>
                        </div>
                    @endif
                </section>
            </div>
        @endif
    </div>
@endsection
