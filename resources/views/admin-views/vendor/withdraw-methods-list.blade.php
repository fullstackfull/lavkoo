@extends('layouts.admin.app')

@section('title', translate('withdraw_method_list'))

@section('content')
    @php
        $isForCustomers = (bool) getWebConfig(name: 'auction_feature_status');
        $search = requestString('searchValue');
        $comma = Session::get('direction') === 'rtl' ? '، ' : ', ';
    @endphp
    <x-k.area name="shops" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('how_a_shop_can_be_paid')">
            <x-slot:actions>
                <a href="{{route('admin.third-party.withdraw-method.add')}}" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" />{{ translate('add_a_way_of_being_paid') }}</a>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-payment-method-menu')

        <header class="k-blanks__head">
            <h2 class="k-title">{{ translate('the_forms_a_shop_fills_to_be_paid') }}</h2>
            <form action="{{ url()->current() }}" method="get" class="k-search" role="search">
                <x-k.icon name="search" :size="15" />
                <input type="search" name="searchValue" class="k-input" value="{{ $search }}" placeholder="{{ translate('Search_by_withdraw_method_name') }}" aria-label="{{ translate('Search_by_withdraw_method_name') }}">
            </form>
        </header>

        <ul class="k-blanks">
            @foreach($withdrawalMethods as $withdrawalMethod)
                @php
                    $isOffered = $withdrawalMethod['is_active'] == 1;
                    $for = array_filter([
                        $withdrawalMethod['vendor_status'] ? translate('Vendor') : null,
                        $withdrawalMethod['customer_status'] && $isForCustomers ? translate('Customer') : null,
                    ]);
                @endphp
                <li @class(['k-blanks__one', 'is-offered' => $isOffered])>
                    @include('admin-views.vendor.partials._payout-form', ['row' => $withdrawalMethod, 'name' => $withdrawalMethod['method_name'], 'lines' => $withdrawalMethod['method_fields'], 'for' => implode($comma, $for), 'first' => $withdrawalMethod['is_default'] == 1])
                    <div class="k-blanks__do">
                        @if ($withdrawalMethod['is_default'] == 1)
                            <span class="k-blanks__state" title="{{ translate('the_first_way_stays_until_another_takes_its_place') }}">{{ translate($isOffered ? 'offered_to_the_shops' : 'not_offered_now') }}</span>
                        @else
                            <form action="{{route('admin.third-party.withdraw-method.status-update')}}" method="post" id="withdrawal-method-status{{$withdrawalMethod['id']}}-form" class="no-reload-form reload-true">
                                @csrf
                                <input type="hidden" name="id" value="{{$withdrawalMethod['id']}}">
                                <label class="switcher" for="withdrawal-method-status{{$withdrawalMethod['id']}}">
                                    <input
                                        class="switcher_input custom-modal-plugin"
                                        type="checkbox" value="1" name="status"
                                        id="withdrawal-method-status{{$withdrawalMethod['id']}}"
                                        {{ $withdrawalMethod['is_active'] == 1 ? 'checked':'' }}
                                        data-modal-type="input-change-form"
                                        data-modal-form="#withdrawal-method-status{{$withdrawalMethod['id']}}-form"
                                        data-on-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/receipt.webp') }}"
                                        data-off-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/receipt.webp') }}"
                                        data-on-title="{{ translate('offer_this_way_to_the_shops') }}: {{ $withdrawalMethod['method_name'] }}"
                                        data-off-title="{{ translate('no_longer_offer_this_way') }}: {{ $withdrawalMethod['method_name'] }}"
                                        data-on-message="<p>{{ translate('shops_can_choose_it_when_they_ask_for_money') }}</p>"
                                        data-off-message="<p>{{ translate('shops_can_no_longer_choose_it_requests_already_made_stay') }}</p>"
                                        data-on-button-text="{{ translate('turn_on') }}"
                                        data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <label class="k-blanks__state" for="withdrawal-method-status{{$withdrawalMethod['id']}}">{{ translate($isOffered ? 'offered_to_the_shops' : 'not_offered_now') }}</label>
                            @if ($isOffered)
                                <form action="{{route('admin.third-party.withdraw-method.default-status')}}" method="post" id="withdrawal-method-default{{$withdrawalMethod['id']}}-form" class="no-reload-form reload-true">
                                    @csrf
                                    <input type="hidden" name="id" value="{{$withdrawalMethod['id']}}">
                                    <label class="k-round k-blanks__make-first" for="withdrawal-method-default{{$withdrawalMethod['id']}}" data-k-tip="{{ translate('show_it_first') }}">
                                        <input
                                            class="visually-hidden custom-modal-plugin"
                                            type="checkbox" value="1" name="status"
                                            id="withdrawal-method-default{{$withdrawalMethod['id']}}"
                                            aria-label="{{ translate('show_it_first') }} {{ $withdrawalMethod['method_name'] }}"
                                            data-modal-type="input-change-form"
                                            data-modal-form="#withdrawal-method-default{{$withdrawalMethod['id']}}-form"
                                            data-on-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/star.webp') }}"
                                            data-off-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/star.webp') }}"
                                            data-on-title="{{ translate('show_this_way_first') }}: {{ $withdrawalMethod['method_name'] }}"
                                            data-off-title="{{ translate('show_this_way_first') }}: {{ $withdrawalMethod['method_name'] }}"
                                            data-on-message="<p>{{ translate('shops_find_it_chosen_when_they_ask_for_money') }}</p>"
                                            data-off-message="<p>{{ translate('shops_find_it_chosen_when_they_ask_for_money') }}</p>"
                                            data-on-button-text="{{ translate('show_it_first') }}"
                                            data-off-button-text="{{ translate('show_it_first') }}">
                                        <x-k.icon name="star" :size="17" />
                                    </label>
                                </form>
                            @endif
                        @endif
                        <a class="k-round" href="{{route('admin.third-party.withdraw-method.edit',[$withdrawalMethod->id])}}" aria-label="{{ translate('edit') }} {{ $withdrawalMethod['method_name'] }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="17" /></a>
                        @if(!$withdrawalMethod->is_default)
                            <button type="button" class="k-round delete-data" data-id="delete-{{$withdrawalMethod->id}}" aria-label="{{ translate('delete') }} {{ $withdrawalMethod['method_name'] }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="17" /></button>
                            <form action="{{route('admin.third-party.withdraw-method.delete',[$withdrawalMethod->id])}}" method="post" id="delete-{{$withdrawalMethod->id}}">
                                @csrf @method('delete')
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($withdrawalMethods->hasPages())
            <div class="k-pager">
                <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $withdrawalMethods->firstItem() }}–{{ $withdrawalMethods->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $withdrawalMethods->total() }}</span></span>
                <div>{!! $withdrawalMethods->appends(request()->except('page'))->links() !!}</div>
            </div>
        @endif
        @if(count($withdrawalMethods)==0)
            @if ($search !== '')
                <x-k.empty scene="search_none" :title="translate('no_way_of_that_name')">
                    <x-slot:action><x-k.button variant="secondary" :href="route('admin.third-party.withdraw-method.list')">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="receipt" :title="translate('no_withdraw_method_found')" :text="translate('without_a_way_no_shop_can_ask_for_its_money')">
                    <x-slot:action><x-k.button variant="primary" icon="plus" :href="route('admin.third-party.withdraw-method.add')">{{ translate('add_a_way_of_being_paid') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @endif
        @endif
    </div>
@endsection
