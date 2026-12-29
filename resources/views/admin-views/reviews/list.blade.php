@extends('layouts.admin.app')

@section('title', translate('customer_reviews'))

@section('content')
    @php
        $asked = array_filter(request()->only(['searchValue', 'product_id', 'vendor_id', 'customer_id', 'status', 'from', 'to', 'rating', 'answer']), static fn ($value, $name) => is_scalar($value) && (string) $value !== '' && !($name === 'customer_id' && $value === 'all'), ARRAY_FILTER_USE_BOTH);
        $list = static fn (array $filters): string => route('admin.reviews.list', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $isAskedFor = static fn (string $name): bool => array_key_exists($name, $asked);
        $applied = array_filter([
            [translate('search'), requestString('searchValue'), ['searchValue']],
            [translate('rating'), $isAskedFor('rating') ? requestString('rating') . ' / 5' : '', ['rating']],
            [translate('date'), trim(requestString('from') . ' – ' . requestString('to'), ' –'), ['from', 'to']],
            [translate('product'), $product?->nameForItsReader() ?? '', ['product_id']],
            [translate('vendor'), $isAskedFor('vendor_id') ? ($asked['vendor_id'] == 0 ? getInHouseShopConfig(key: 'name') : $vendor?->name) : '', ['vendor_id']],
            [translate('customer'), $isAskedFor('customer_id') ? (collect($customers)->firstWhere('id', $asked['customer_id'])['text'] ?? '') : '', ['customer_id']],
        ], static fn (array $filter): bool => (string) $filter[1] !== '');
        $total = array_sum($stars);
        $mean = $total > 0 ? array_sum(array_map(static fn (int $star, int $many): int => $star * $many, array_keys($stars), $stars)) / $total : 0;
        $isWaiting = requestString('answer') === 'waiting';
        $isHidden = $isAskedFor('status') && $asked['status'] == 0;
    @endphp

    <x-k.area name="shelf" script />
    <div class="content container-fluid k-heard">
        <x-k.page-header :title="translate('customer_reviews')" :subtitle="translate('what_people_say_of_the_goods')" />

        <section class="k-spread k-heard__spread" aria-label="{{ translate('rating') }}">
            <div class="k-spread__mean">
                <strong class="k-num">{{ $total > 0 ? sprintf('%.1f', $mean) : '–' }}</strong>
                @include('admin-views.reviews.partials._stars', ['rating' => $mean])
                <small>{{ translate('reviews') }}: <span class="k-num">{{ number_format($total) }}</span></small>
            </div>
            <ol class="k-spread__bars">
                @foreach ($stars as $star => $many)
                    <li>
                        <a href="{{ $list(requestString('rating') === (string) $star ? $without('rating') : ['rating' => $star] + $asked) }}" aria-label="{{ $star }} / 5: {{ number_format($many) }}" @if (requestString('rating') === (string) $star) aria-current="true" @endif>
                            <span class="k-num">{{ $star }}</span><i style="--k-part:{{ $total > 0 ? round($many / $total * 100, 1) : 0 }}%"></i><span class="k-num">{{ number_format($many) }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
            <a class="k-heard__wait" href="{{ $list($isWaiting ? $without('answer') : ['answer' => 'waiting'] + $without('status', 'vendor_id')) }}" @if ($isWaiting) aria-current="true" @endif>
                <b class="k-num" data-k-count="{{ $waiting }}">{{ number_format($waiting) }}</b>
                <span>{{ translate('wait_for_your_answer') }}</span>
            </a>
        </section>

        <x-k.data-view class="k-shelf-list" :title="translate('Customer_Reviews_List')" :count="number_format($reviews->total())"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Id,_Product,_Reviewer,_Review')">
            <x-slot:quick>
                <a class="k-quick" href="{{ $list($without('status', 'answer')) }}" @if (!$isWaiting && !$isAskedFor('status')) aria-current="true" @endif>{{ translate('all') }}</a>
                <a class="k-quick" href="{{ $list(['status' => 1] + $without('answer')) }}" @if ($isAskedFor('status') && !$isHidden) aria-current="true" @endif>{{ translate('shown_in_the_shop') }}</a>
                <a class="k-quick" href="{{ $list(['status' => 0] + $without('answer')) }}" @if ($isHidden) aria-current="true" @endif>{{ translate('hidden') }} <span class="k-num">{{ number_format($hidden) }}</span></a>
            </x-slot:quick>

            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.reviews.export', $asked) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#reviewFilterOffcanvas">{{ translate('Filter') }}</x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as [$label, $chosen, $names])
                        <x-k.chip :key="$label" :without="$list($without(...$names))"><bdi>{{ $chosen }}</bdi></x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <div class="k-voices">
                @foreach ($reviews as $key => $review)
                    @include('admin-views.reviews.partials._voice')
                @endforeach
            </div>

            @if(count($reviews)==0)
                <x-k.empty :scene="$asked ? 'search_none' : 'star'" :title="translate('no_review_found')" :text="request('searchValue') ? translate('no_review_matches_your_search') : null">
                    @if ($asked)
                        <x-slot:action><x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($reviews->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $reviews->firstItem() }}–{{ $reviews->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($reviews->total()) }}</span></span>
                    <div>{!! $reviews->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @foreach($reviews as $key => $review)
        @include("admin-views.reviews._review-modal", ['review' => $review])
    @endforeach
    @include('admin-views.reviews.partials._filter-offcanvas')
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/search-product.js')}}"></script>
    <script>
        $(document).ready(function () {

            function toggleCustomDate(wrapper) {
                let selectValue = wrapper.find('.date-type-select').val();

                if (selectValue === 'custom') {
                    wrapper.find('.custom-date-div').slideDown(200);
                } else {
                    wrapper.find('.custom-date-div').slideUp(200);
                    wrapper.find('.custom-date-div input').val('');
                }
            }

            $(document).on('change', '.date-type-select', function () {
                let wrapper = $(this).closest('.date-filter-wrapper');
                toggleCustomDate(wrapper);
            });

            $('.date-filter-wrapper').each(function () {
                toggleCustomDate($(this));
            });

        });
    </script>
@endpush
