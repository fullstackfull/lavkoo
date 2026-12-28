@php
    use App\Services\Deals\DealsByTheirDays;
    use Carbon\Carbon;
@endphp
@extends('layouts.admin.app')

@section('title', translate('feature_Deal'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('featured_deals')" :subtitle="translate('a_shelf_of_chosen_products_that_stands_for_some_days')">
            <x-slot:actions>
                @if ($promotionMarkets->mayChangeWhatEveryMarketShares())
                    <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#prioritySetModal"><x-k.icon name="sort" :size="16" /> {{ translate('product_priority_Setup') }}</button>
                @endif
                <x-k.button variant="primary" icon="plus" :href="route('admin.deal.feature-add')">{{ translate('Create_Featured_Deal') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.data-view :title="translate('shelves')" :count="$flashDeals->total()"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_title')">
            <x-slot:quick>@include('admin-views.deal.partials._by-their-days', ['listRoute' => 'admin.deal.feature'])</x-slot:quick>

            <div class="k-cabinet">
                @foreach($shelves as $deal)
                    @php
                        $isExpired = Carbon::parse($deal['end_date'])->endOfDay()->isPast();
                        $mayChangeDeal = $promotionMarkets->mayChange($deal);
                        $state = DealsByTheirDays::stateOf(deal: $deal);
                        $length = DealsByTheirDays::lengthOf(deal: $deal);
                        $goOff = $isExpired || $deal['status'] == 1 ? collect() : $promotionMarkets->wouldGoOffFor(promotion: $deal);
                    @endphp
                    <article class="k-shelved is-{{ $state }}">
                        <header>
                            <h3 dir="auto">{{ $deal['title'] }}</h3>
                            <p>@include('admin-views.deal.partials._markets-of', ['promotion' => $deal]) @include('admin-views.deal.partials._state')</p>
                        </header>
                        <a class="k-shelved__goods" href="{{route('admin.deal.add-product',[$deal['id']]) }}" aria-label="{{ translate('products') }}: {{ $deal['title'] }}">@include('admin-views.deal.partials._what-stands-on-the-shelf')</a>
                        <div class="k-shelved__days">
                            <time>{{ dateForItsReaders($deal['start_date'], 'j F') }}</time>
                            <span @class(['k-hung', 'is-close' => $length['long'] > 62]) style="--k-long:{{ $length['long'] }};--k-past:{{ $length['gone'] }}" role="img" aria-label="{{ translate('days') }}: {{ $length['long'] }}"></span>
                            <time>{{ dateForItsReaders($deal['end_date'], 'j F Y') }}</time>
                        </div>
                        <div class="k-shelved__do">
                            <form action="{{route('admin.deal.feature-status') }}" method="post"
                                  id="feature-status{{$deal['id'] }}-form" class="no-reload-form reload-true">
                                @csrf
                                <input type="hidden" name="id" value="{{$deal['id'] }}">
                                <label class="switcher" for="feature-status{{ $deal['id'] }}"
                                       @if($isExpired) data-bs-toggle="tooltip" data-bs-placement="top" title="{{ translate('This_deal_has_expired_and_cannot_be_updated.') }}" @endif>
                                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                                           id="feature-status{{$deal['id'] }}"
                                           @disabled($isExpired || !$mayChangeDeal)
                                           {{ $deal['status'] == 1 ? 'checked':'' }}
                                           aria-label="{{ translate('status') }}: {{ $deal['title'] }}"
                                           data-modal-type="input-change-form"
                                           data-modal-form="#feature-status{{$deal['id'] }}-form"
                                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/feature-status-on.png') }}"
                                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/feature-status-off.png') }}"
                                           data-on-title="{{ translate('Want_to_Turn_ON_Featured_Deal_Status').'?' }}"
                                           data-off-title="{{ translate('Want_to_Turn_OFF_Featured_Deal_Status').'?' }}"
                                           data-on-message="<p>{{ translate('if_enabled_this_featured_deal_will_be_available_on_the_website_and_customer_app') }}</p>@if ($goOff->isNotEmpty())<p>{{ translate('this_will_be_switched_off_then') }}: <b>{{ e($goOff->pluck('title')->implode(', ')) }}</b></p>@endif"
                                           data-off-message="<p>{{ translate('if_disabled_this_featured_deal_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                           data-on-button-text="{{ translate('turn_on') }}"
                                           data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            @if ($mayChangeDeal)
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{route('admin.deal.edit',[$deal['id']]) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $deal['title'] }}"><x-k.icon name="edit" :size="16" /></a>
                            @endif
                            <a class="k-btn k-btn--secondary k-btn--sm" href="{{route('admin.deal.add-product',[$deal['id']]) }}"><x-k.icon name="bottle" :size="16" /> {{ translate('products') }}</a>
                        </div>
                    </article>
                @endforeach
            </div>

            @if(count($flashDeals)==0)
                <x-k.empty :scene="request()->hasAny(['searchValue', 'days']) ? 'search_none' : 'shelf'" :title="translate('no_data_found')"
                           :text="request('searchValue') ? translate('no_deal_matches_your_search') : null">
                    <x-slot:action>
                        <x-k.button variant="primary" icon="plus" :href="route('admin.deal.feature-add')">{{ translate('Create_Featured_Deal') }}</x-k.button>
                    </x-slot:action>
                </x-k.empty>
            @endif

            @if ($flashDeals->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $flashDeals->firstItem() }}–{{ $flashDeals->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $flashDeals->total() }}</span>
                    </span>
                    <div>{!! $flashDeals->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>

        @include('admin-views.deal.partials._who-pays-for-a-deal')
    </div>

    @if ($promotionMarkets->mayChangeWhatEveryMarketShares())
        @include('admin-views.deal.partials._order-of-the-products', [
            'kind' => 'feature-deal',
            'type' => 'feature_deal_priority',
            'order' => $featureDealPriority,
            'byItself' => translate('currently_sorting_this_section_based_on_latest_add'),
        ])
    @endif
@endsection
@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
