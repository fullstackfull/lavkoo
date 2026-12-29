@extends('layouts.vendor.app')
@section('title', translate('delivery_men'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $asked = array_filter(['stands' => requestString('stands'), 'holds' => requestString('holds')]);
        $kept = array_filter(['search' => requestString('search'), 'sort_by' => requestString('sort_by')]);
        $isNarrowed = $asked || requestString('search') !== '';
        $toggled = static fn (string $name, string $value): string => route('vendor.delivery-man.list', $kept + (($asked[$name] ?? null) === $value ? array_diff_key($asked, [$name => null]) : [$name => $value] + $asked));
        $deliveryManSortOptions = ['latest' => translate('newest_first'), 'oldest' => translate('oldest_first'), 'rating' => translate('best_rated_first')];
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('delivery_men')" :subtitle="translate('what_each_rider_carries_holds_and_is_owed')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{route('vendor.delivery-man.export',['search' => request('search'), 'sort_by' => request('sort_by')] + $asked)}}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
                <a href="{{route('vendor.delivery-man.index')}}" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" /> {{translate('add_Delivery_Man')}}</a>
            </x-slot:actions>
        </x-k.page-header>

        @if ($glance['stands']['all'] > 0)
            @include('partials._scooter-mould')
            <section class="k-yard">
                <header class="k-night k-yard__awning">
                    <a class="is-lead" href="{{ $toggled('stands', 'road') }}" @if (($asked['stands'] ?? null) === 'road') aria-current="true" @endif><b class="k-num">{{ $glance['stands']['road'] }}</b><span>{{ translate('orders_out_right_now') }}</span></a>
                    @if ($glance['cash']->isNotEmpty())
                        <a href="{{ $toggled('holds', '1') }}" @if (($asked['holds'] ?? null) === '1') aria-current="true" @endif><span class="k-yard__sums">@foreach ($glance['cash'] as $pouch)<b class="k-num">{{ $pouch['written'] }}</b>@endforeach</span><span>{{ translate('your_cash_with_the_riders') }}</span></a>
                    @else
                        <p><span>{{ translate('all_your_cash_is_in_the_shop') }}</span></p>
                    @endif
                    @if ($glance['waitForPay'] && app(\App\Services\Marketplace\OpenDoors::class)->named('vendor.delivery-man.withdraw.index'))<a class="is-waiting" href="{{ route('vendor.delivery-man.withdraw.index', ['status' => 'pending']) }}"><b class="k-num">{{ $glance['waitForPay'] }}</b><span>{{ translate('riders_waiting_for_your_payment') }}</span></a>@endif
                </header>

                @if ($glance['stands']['all'] > 1)
                    <div class="k-yard__ask">
                        <form method="get" role="search">
                            @foreach ($asked + array_diff_key($kept, ['search' => null]) as $askedName => $askedValue)<input type="hidden" name="{{ $askedName }}" value="{{ $askedValue }}">@endforeach
                            <div class="k-search"><x-k.icon name="search" :size="15" /><input type="search" class="k-input" name="search" value="{{ requestString('search') }}" placeholder="{{ translate('search_by_Name_or_Email_or_Phone') }}" aria-label="{{ translate('search_by_Name_or_Email_or_Phone') }}"></div>
                        </form>
                        <nav class="k-riders__order" aria-label="{{ translate('Sorting') }}">
                            @foreach($deliveryManSortOptions as $sortKey => $sortLabel)
                                @php($sortActive = $sortKey === 'latest' ? (empty(request('sort_by')) || request('sort_by') == 'latest') : request('sort_by') == $sortKey)
                                <a href="{{ route('vendor.delivery-man.list', ['sort_by' => $sortKey, 'search' => request('search')] + $asked) }}" @if ($sortActive) aria-current="true" @endif>{{ $sortLabel }}</a>
                            @endforeach
                        </nav>
                    </div>
                @endif

                <ol class="k-yard__lanes" id="set-rows">
                    @foreach($deliveryMen as $deliveryMan)
                        @include('vendor-views.delivery-man.partials._lane', ['now' => $each[$deliveryMan['id']]])
                    @endforeach
                </ol>
                @if(count($deliveryMen)==0)
                    <x-k.empty scene="search_none" :title="translate('No_Deliveryman_Found')" :text="translate('no_rider_matches_what_you_asked_for')">
                        <x-slot:action><x-k.button variant="secondary" :href="route('vendor.delivery-man.list')">{{ translate('show_all_riders') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @endif
            </section>
            @if ($deliveryMen->hasPages())
                <div class="k-pager">
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $deliveryMen->firstItem() }}–{{ $deliveryMen->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $deliveryMen->total() }}</span></span>
                    <div>{!! $deliveryMen->appends(request()->except('page'))->links() !!}</div>
                </div>
            @endif
        @else
            <x-k.empty class="k-yard__nobody" scene="van" :title="translate('No_Deliveryman_Found')" :text="translate('a_rider_of_your_own_brings_orders_the_same_day')">
                <x-slot:action><x-k.button variant="primary" icon="plus" :href="route('vendor.delivery-man.index')">{{ translate('add_Delivery_Man') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif
    </div>
    <span id="deliveryman-status-message" data-text="{{translate("status_updated_successfully")}}"></span>
@endsection

@push('script_2')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/deliveryman.js')}}"></script>
@endpush
