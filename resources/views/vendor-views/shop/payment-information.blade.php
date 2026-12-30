@extends('layouts.vendor.app')

@section('title', translate('Payment_Information'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/plugins/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    @php($first = $vendorWithdrawMethods->firstWhere('is_default', 1))
    @php($others = $vendorWithdrawMethods->getCollection()->reject(fn ($method) => $first && $method->id === $first->id))
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Payment_Information')" :subtitle="translate('the_accounts_and_wallets_your_earnings_are_sent_to')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" data-toggle="offcanvas" data-target=".add-payment-offcanvas">{{ translate('add_payment_info') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('vendor-views.shop.inline-menu')

        @if ($first)
            <section class="k-firstcard" aria-label="{{ translate('your_first_choice') }}">
                @include('vendor-views.shop.partials._pay-card', ['method' => $first])
                <div class="k-firstcard__said">
                    <h2>{{ translate('your_first_choice') }}</h2>
                    <p>{{ translate('it_is_chosen_by_itself_when_you_ask_for_your_money') }}</p>
                    @if ($accountsNameMarkets)
                        <p class="k-paid-market">@if ($first->country)<x-k.flag :market="$first->country" :size="22" />{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $first->country) }}@else<x-k.icon name="globe" :size="19" />{{ translate('every_market') }}@endif</p>
                    @endif
                    @include('vendor-views.shop.partials._pay-card-keys', ['method' => $first])
                </div>
            </section>
        @endif

        @if ($vendorWithdrawMethods->total() > 1 || requestString('search'))
            <div class="k-cards-head">
                <h2>{{ $first ? translate('the_others') : translate('payment_method_list') }}</h2>
                <form action="{{ url('vendor/shop/payment-information') }}" method="GET" role="search">
                    @csrf
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" name="search" value="{{ requestString('search') }}" class="k-input" placeholder="{{ translate('Search_By_Method_Name') }}" aria-label="{{ translate('Search_By_Method_Name') }}">
                    </div>
                </form>
            </div>
        @endif

        @if ($vendorWithdrawMethods->isEmpty() && requestString('search'))
            <x-k.empty scene="search_none" :title="translate('no_card_has_this_name')">
                <x-slot:action><x-k.button :href="route('vendor.shop.payment-information.index')">{{ translate('show_all') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @elseif ($vendorWithdrawMethods->isEmpty())
            <x-k.empty scene="card" :title="translate('no_payment_info_added_yet')" :text="translate('write_down_where_your_earnings_shall_go_and_you_can_ask_for_them')">
                <x-slot:action>
                    <x-k.button variant="primary" icon="plus" data-toggle="offcanvas" data-target=".add-payment-offcanvas">{{ translate('add_payment_info') }}</x-k.button>
                </x-slot:action>
            </x-k.empty>
        @else
            <ul class="k-cards">
                @foreach ($others as $method)
                    <li>
                        @include('vendor-views.shop.partials._pay-card')
                        @if ($accountsNameMarkets)
                            <p class="k-paid-market">@if ($method->country)<x-k.flag :market="$method->country" :size="22" />{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $method->country) }}@else<x-k.icon name="globe" :size="19" />{{ translate('every_market') }}@endif</p>
                        @endif
                        @include('vendor-views.shop.partials._pay-card-keys')
                    </li>
                @endforeach
                <li>
                    <button type="button" class="k-paynew" data-toggle="offcanvas" data-target=".add-payment-offcanvas">
                        <x-k.icon name="plus" :size="26" /><b>{{ $others->isEmpty() ? translate('add_a_second_way') : translate('add_payment_info') }}</b>
                    </button>
                </li>
            </ul>
        @endif
        {{ $vendorWithdrawMethods->links() }}

        <div class="add-payment-offcanvas offcanvas-sidebar k-asks" role="dialog" aria-modal="true" aria-labelledby="add-payment-name">
            <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
            <div class="offcanvas-content">
                <header class="offcanvas-header">
                    <h2 id="add-payment-name">{{ translate('add_payment_info') }}</h2>
                    <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
                </header>
                <form id="add-payment-info-form" class="k-rest" method="post" action="{{ route('vendor.shop.payment-information.add') }}">
                    @csrf
                    <div class="offcanvas-body">
                        <x-k.field :label="translate('how_are_you_paid')" for="withdraw-method-new" required>
                            <select name="withdraw_method_id" class="form-control payment_method" id="withdraw-method-new" required>
                                <option value="">{{ translate('select_payment_method') }}</option>
                                @foreach ($withdrawalMethods as $method)
                                    <option value="{{ $method->id }}"
                                        {{ $method['is_default'] ? 'selected' : '' }}>
                                        {{ $method?->method_name ?? '' }}
                                    </option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('how_do_you_call_it')" for="method-name-new" :hint="translate('a_name_that_helps_you_tell_it_from_the_others')" required>
                            <input type="text" class="form-control" value="" id="method-name-new" placeholder="{{ translate('for_example_the_account_of_the_shop') }}" name="method_name" dir="auto" required>
                        </x-k.field>
                        <div class="dynamic_fields_wrapper k-rest__fields">
                            @foreach ($withdrawalMethods as $method)
                                @if ($method['is_default'])
                                    @include('vendor-views.shop.dynamic-payment-information', ['data' => $method['method_fields']])
                                @endif
                            @endforeach
                        </div>
                        @if ($accountsNameMarkets)
                            @include('vendor-views.partials._market-of-a-row', [
                                'fieldId' => 'market-of-a-new-account', 'offered' => $accountsNameMarkets, 'chosen' => null,
                                'help' => translate('the_payouts_of_this_market_are_sent_to_this_account'),
                            ])
                        @endif
                        <x-k.line kind="switch" for="status-of-a-new-card" :label="translate('offered_when_you_ask_for_your_money')" :hint="translate('you_can_choose_it_when_you_ask_for_your_money')">
                            <label class="switcher">
                                <input type="checkbox" value="1" name="status" id="status-of-a-new-card" class="switcher_input">
                                <span class="switcher_control"></span>
                            </label>
                        </x-k.line>
                    </div>
                    <footer class="offcanvas-footer k-asks__foot">
                        <button type="reset" class="k-btn k-btn--secondary reset">{{ translate('reset') }}</button>
                        <button type="submit" class="k-btn k-btn--primary save-btn" data-form-id="add-payment-info-form">{{ translate('save') }}</button>
                    </footer>
                </form>
            </div>
        </div>
        @include('vendor-views.shop.partials._payment-information-modals')
    </div>

    <span id="route-shop-payment-information-edit" data-route="{{ route('vendor.shop.payment-information.update') }}"></span>
    <span id="route-shop-payment-information-methods" data-route="{{ route('vendor.shop.payment-information.dynamic-fields') }}"></span>

    @include('layouts.vendor.partials.offcanvas._payment-information')
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/business-settings/payment-information.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/plugins/intl-tel-input/js/intlTelInput.js') }}"></script>
    @include('partials._words-of-borrowed-parts')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/country-picker-init.js') }}"></script>
@endpush
