{{-- The visitors' book of the shop: on the left leaf how the stars spread and, on a ribbon, what waits for an answer; on the right leaf the words themselves with the shop's answer under them. Expects $reviews, $stars, $waiting, $hidden, $products, $product, $customers. --}}
@extends('layouts.vendor.app')

@section('title', translate('what_your_customers_say'))

@section('content')
    @php
        $vendorReviewReplyStatus = getWebConfig('vendor_review_reply_status') ?? 0;
        $asked = array_filter(request()->only(['searchValue', 'product_id', 'customer_id', 'status', 'from', 'to', 'rating', 'answer']), static fn ($value, $name) => is_scalar($value) && (string) $value !== '' && !($name === 'customer_id' && $value === 'all'), ARRAY_FILTER_USE_BOTH);
        $list = static fn (array $filters): string => route('vendor.reviews.index', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $isAskedFor = static fn (string $name): bool => array_key_exists($name, $asked);
        $day = static fn (string $date): string => $date !== '' && strtotime($date) ? dateForItsReaders(date: $date, format: 'j F Y') : '…';
        $isWaiting = requestString('answer') === 'waiting';
        $isHidden = $isAskedFor('status') && $asked['status'] == 0;
        $applied = array_filter([
            [translate('search'), requestString('searchValue'), ['searchValue']],
            [translate('stars'), requestString('rating'), ['rating']],
            [translate('date'), $isAskedFor('from') || $isAskedFor('to') ? $day(requestString('from')) . ' – ' . $day(requestString('to')) : '', ['from', 'to']],
            [translate('product'), $product['name'] ?? '', ['product_id']],
            [translate('customer'), $isAskedFor('customer_id') ? (collect($customers)->firstWhere('id', $asked['customer_id'])['text'] ?? '') : '', ['customer_id']],
        ], static fn (array $filter): bool => (string) $filter[1] !== '');
        $total = array_sum($stars);
        $mean = $total > 0 ? array_sum(array_map(static fn (int $star, int $many): int => $star * $many, array_keys($stars), $stars)) / $total : 0;
        $most = max(1, ...array_values($stars));
        $asks = Session::get('direction') === 'rtl' ? '؟' : '?';
    @endphp

    <x-k.area name="shop-day" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_your_customers_say')" />

        <div class="k-visitors">
            <aside class="k-visitors__figures">
                <p class="k-visitors__mean"><strong class="k-num">{{ $total > 0 ? sprintf('%.1f', $mean) : '–' }}</strong> <span>{{ translate('out_of_five_stars') }}</span></p>
                <ol class="k-visitors__stars" aria-label="{{ translate('rating') }}">
                    @foreach ($stars as $star => $many)
                        <li>
                            <a href="{{ $list(requestString('rating') === (string) $star ? $without('rating') : ['rating' => $star] + $asked) }}" aria-label="{{ translate('stars') }}: {{ $star }}, {{ translate('reviews') }}: {{ number_format($many) }}" @if (requestString('rating') === (string) $star) aria-current="true" @endif>
                                <span class="k-stars" style="--k-part:{{ $star * 20 }}%"></span><i style="--k-part:{{ round($many / $most * 100, 1) }}%"></i><b class="k-num">{{ number_format($many) }}</b>
                            </a>
                        </li>
                    @endforeach
                </ol>
                @if ($vendorReviewReplyStatus)
                    @if ($waiting || $isWaiting)
                    <a class="k-visitors__ribbon" href="{{ $list($isWaiting ? $without('answer') : ['answer' => 'waiting'] + $without('status')) }}" @if ($isWaiting) aria-current="true" @endif>
                        <b class="k-num">{{ number_format($waiting) }}</b> <span>{{ translate('wait_for_your_answer') }}</span>
                    </a>
                    @endif
                @endif
            </aside>

            <x-k.data-view class="k-visitors__leaf" searchName="searchValue" :searchValue="requestString('searchValue')"
                           :searchPlaceholder="translate('search_by_Id,_Product,_Reviewer,_Review')">
                <x-slot:quick>
                    <a class="k-quick" href="{{ $list($without('status', 'answer')) }}" @if (!$isWaiting && !$isAskedFor('status')) aria-current="true" @endif>{{ translate('all') }}</a>
                    <a class="k-quick" href="{{ $list(['status' => 1] + $without('answer')) }}" @if ($isAskedFor('status') && !$isHidden) aria-current="true" @endif>{{ translate('shown_in_the_shop') }}</a>
                    <a class="k-quick" href="{{ $list(['status' => 0] + $without('answer')) }}" @if ($isHidden) aria-current="true" @endif>{{ translate('hidden') }}@if ($hidden) <span class="k-num">{{ number_format($hidden) }}</span>@endif</a>
                </x-slot:quick>
                <x-slot:actions>
                    <button type="button" class="k-btn k-btn--secondary" data-toggle="offcanvas" data-target="#reviewFilterOffcanvas"><x-k.icon name="filter" :size="16" /> {{ translate('Filter') }}</button>
                    <a class="k-btn k-btn--secondary" href="{{ route('vendor.reviews.export', $asked) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
                </x-slot:actions>
                @if ($applied)
                    <x-slot:filters>
                        @foreach ($applied as [$label, $chosen, $names])
                            <x-k.chip :key="$label" :without="$list($without(...$names))"><bdi>{{ $chosen }}</bdi></x-k.chip>
                        @endforeach
                        <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                    </x-slot:filters>
                @endif

                @foreach ($reviews as $review)
                    @if ($review->product)
                        @include('vendor-views.reviews.partials._entry')
                    @endif
                @endforeach

                @if ($reviews->isEmpty())
                    @if ($asked)
                        <x-k.empty scene="search_none" :title="translate('no_review_found')" :text="translate('no_customer_said_anything_that_fits')">
                            <x-slot:action><x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                        </x-k.empty>
                    @else
                        <x-k.empty scene="star" :title="translate('nobody_wrote_about_your_products_yet')" :text="translate('a_customer_can_write_once_the_order_is_delivered')" />
                    @endif
                @else
                    <x-slot:pager>
                        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $reviews->firstItem() }}–{{ $reviews->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($reviews->total()) }}</span></span>
                        <div>{!! $reviews->appends(request()->except('page'))->links() !!}</div>
                    </x-slot:pager>
                @endif
            </x-k.data-view>
        </div>
    </div>
    @include('vendor-views.reviews.partials._filter-offcanvas')
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/search-product.js')}}"></script>
@endpush
