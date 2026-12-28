@php
    use App\Services\Deals\DealsByTheirDays;
    use Carbon\Carbon;
@endphp
@extends('layouts.admin.app')

@section('title', translate('flash_Deal'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('flash_deals')" :subtitle="translate('one_flash_deal_runs_in_each_market_at_a_time')">
            <x-slot:actions>
                @if ($promotionMarkets->mayChangeWhatEveryMarketShares())
                    <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#prioritySetModal"><x-k.icon name="sort" :size="16" /> {{ translate('Product_Priority_Setup') }}</button>
                @endif
                <x-k.button variant="primary" icon="plus" :href="route('admin.deal.flash-add')">{{ translate('Create_Flash_Deals') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.deal.partials._flash-on-now')

        <x-k.data-view :title="translate('flash_deal_table')" :count="$flashDeals->total()"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Title')">
            <x-slot:quick>@include('admin-views.deal.partials._by-their-days', ['listRoute' => 'admin.deal.flash'])</x-slot:quick>

            <table class="k-table k-table--folds k-deals">
                <thead>
                <tr>
                    <th>{{ translate('title') }}</th>
                    <th class="k-cell--days">@include('admin-views.deal.partials._days-head')</th>
                    <th class="k-table__num">{{ translate('active_products') }}</th>
                    <th>{{ translate('publish') }}</th>
                    <th><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($flashDeals as $deal)
                    @php
                        $isExpired = Carbon::parse($deal['end_date'])->endOfDay()->isPast();
                        $mayChangeDeal = $promotionMarkets->mayChange($deal);
                        $state = DealsByTheirDays::stateOf(deal: $deal);
                        $goOff = $isExpired || $deal['status'] == 1 ? collect() : $promotionMarkets->wouldGoOffFor(promotion: $deal);
                    @endphp
                    <tr class="is-{{ $state }}">
                        <td class="k-cell--grows">
                            <strong class="k-table__key" dir="auto" title="{{ $deal['title'] }}">{{ $deal['title'] }}</strong>
                            <span class="k-table__under">@include('admin-views.deal.partials._markets-of', ['promotion' => $deal])</span>
                        </td>
                        <td class="k-cell--days">@include('admin-views.deal.partials._days-on-the-calendar')</td>
                        <td class="k-table__num" data-k-name="{{ translate('active_products') }}">
                            <a href="{{ route('admin.deal.add-product', [$deal['id']]) }}" class="k-num">{{ $deal->products_count }}</a>
                        </td>
                        <td class="k-cell--switch">
                            <form action="{{ route('admin.deal.status-update') }}" method="post" id="flash-deal-status{{ $deal['id'] }}-form">
                                @csrf
                                <input type="hidden" name="id" value="{{ $deal['id'] }}">
                                <label class="switcher" for="flash-deal-status{{ $deal['id'] }}"
                                       @if($isExpired) data-bs-toggle="tooltip" data-bs-placement="top" title="{{ translate('This_deal_has_expired_and_cannot_be_updated.') }}" @endif>
                                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                                           id="flash-deal-status{{ $deal['id'] }}"
                                           {{ $deal['status'] == 1 ? 'checked' : '' }}
                                           @disabled($isExpired || !$mayChangeDeal)
                                           aria-label="{{ translate('publish') }}: {{ $deal['title'] }}"
                                           data-modal-type="input-change-form"
                                           data-modal-form="#flash-deal-status{{ $deal['id'] }}-form"
                                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/flash-deal-status-on.png') }}"
                                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/flash-deal-status-off.png') }}"
                                           data-on-title="{{ translate('Want_to_Turn_ON_Flash_Deal_Status') . '?' }}"
                                           data-off-title="{{ translate('Want_to_Turn_OFF_Flash_Deal_Status') . '?' }}"
                                           data-on-message="<p>{{ translate('if_enabled_this_flash_sale_will_be_available_on_the_website_and_customer_app') }}</p>@if ($goOff->isNotEmpty())<p>{{ translate('this_will_be_switched_off_then') }}: <b>{{ e($goOff->pluck('title')->implode(', ')) }}</b></p>@endif"
                                           data-off-message="<p>{{ translate('if_disabled_this_flash_sale_will_be_hidden_from_the_user_website_and_customer_app') }}</p>"
                                           data-on-button-text="{{ translate('turn_on') }}"
                                           data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                        </td>
                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.deal.add-product', [$deal['id']]) }}" data-k-tip="{{ translate('add_product') }}" aria-label="{{ translate('add_product') }}: {{ $deal['title'] }}"><x-k.icon name="bottle" :size="17" /></a>
                                @if ($mayChangeDeal)
                                    <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.deal.update', [$deal['id']]) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $deal['title'] }}"><x-k.icon name="edit" :size="16" /></a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($flashDeals) == 0)
                <x-k.empty :scene="request()->hasAny(['searchValue', 'days']) ? 'search_none' : 'hourglass'" :title="translate('no_data_found')"
                           :text="request('searchValue') ? translate('no_deal_matches_your_search') : null">
                    <x-slot:action>
                        <x-k.button variant="primary" icon="plus" :href="route('admin.deal.flash-add')">{{ translate('Create_Flash_Deals') }}</x-k.button>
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
            'kind' => 'flash-deal',
            'type' => 'flash_deal_priority',
            'order' => $flashDealPriority,
            'byItself' => translate('currently_sorting_this_section_based_on_first_created_products'),
        ])
    @endif
@endsection
@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
