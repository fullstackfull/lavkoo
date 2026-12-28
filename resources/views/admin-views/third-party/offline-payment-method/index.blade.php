@extends('layouts.admin.app')

@section('title', translate('offline_Payment'))

@php
    use App\Services\Payments\WaysToPayInEachMarket as Ways;
    use App\Services\Storefront\StorefrontChoice;

    $kept = array_filter(['searchValue' => requestString('searchValue')]);
    $shows = request('status') === 'active' ? 'active' : (request('status') === 'inactive' ? 'inactive' : 'all');
    $kinds = ['all' => translate('all'), 'active' => translate('shown_to_customers'), 'inactive' => translate('hidden_from_customers')];
@endphp

@section('content')
    <x-k.area name="connections" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payment_methods_setup')">
            <x-slot:actions>
                <a href="{{route('admin.third-party.offline-payment-method.add')}}" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" />{{ translate('add_New_Method') }}</a>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-payment-method-menu')

        @if (!$isOpenToCustomers)
            <x-k.word tone="warning" class="k-transfers__shut">{{ translate('transfer_is_shut_you_open_it_in') }} <a href="{{ route('admin.business-settings.web-config.index') }}" target="_blank">{{ translate('Business_Information') }}</a></x-k.word>
        @elseif ($waysToPay !== [])
            <section class="k-reach" aria-labelledby="k-reach-name">
                <h2 class="k-reach__name" id="k-reach-name">{{ translate('where_customers_can_pay_by_transfer') }}</h2>
                <ul class="k-reach__markets">
                    @foreach ($waysToPay as $market)
                        @php $accounts = count($market['transfers']); @endphp
                        <li @class(['is-reached' => $accounts > 0])>
                            <img src="{{ dynamicAsset(path: 'public/assets/front-end/img/flags/' . strtolower(substr($market['market'], 0, 2)) . '.png') }}" alt="" width="26" height="26" loading="lazy">
                            <span>{{ StorefrontChoice::nameOf(country: $market['market']) }}</span>
                            <small>@if ($accounts > 0)<x-k.icon name="check" :size="13" /><bdi>{{ implode(Session::get('direction') === 'rtl' ? '، ' : ', ', $market['transfers']) }}</bdi>@elseif ($market['ways'][Ways::TRANSFER] === Ways::SHUT){{ translate('shut_for_customers') }}@else{{ translate('no_account_to_transfer_to') }}@endif</small>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section aria-labelledby="k-transfers-name">
            <header class="k-gates__head k-transfers__head">
                <h2 class="k-title k-gates__title" id="k-transfers-name">{{ translate('the_accounts_customers_transfer_to') }}</h2>
                <div class="k-transfers__ask">
                    <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                        @foreach ($kinds as $kind => $kindName)
                            <a href="{{ route('admin.third-party.offline-payment-method.index', $kept + ($kind === 'all' ? [] : ['status' => $kind])) }}" @if ($shows === $kind) aria-current="page" @endif>{{ $kindName }} <span class="k-num">{{ $howMany[$kind] }}</span></a>
                        @endforeach
                    </nav>
                    <form action="{{ route('admin.third-party.offline-payment-method.index') }}" method="GET" class="k-search k-gates__search" role="search">
                        @if ($shows !== 'all')<input type="hidden" name="status" value="{{ $shows }}">@endif
                        <x-k.icon name="search" :size="15" />
                        <input type="search" value="{{ requestString('searchValue') }}" name="searchValue" class="k-input" placeholder="{{ translate('Search_by_payment_method_name') }}" aria-label="{{ translate('Search_by_payment_method_name') }}">
                    </form>
                </div>
            </header>

            <ul class="k-transfers">
                @foreach ($methods->sortByDesc('status') as $method)
                    <li @class(['k-transfer', 'is-shown' => $method->status == 1])>
                        @include('admin-views.third-party.offline-payment-method._slip', ['row' => $method, 'name' => $method->method_name, 'told' => $method->method_fields, 'asked' => $method->method_informations])
                        <div class="k-transfer__do">
                            <form action="{{route('admin.third-party.offline-payment-method.update-status')}}" method="post" id="method-status{{$method['id']}}-form" class="method-status-form">
                                @csrf
                                <input type="hidden" name="id" value="{{$method['id']}}">
                                <x-k.step-up :id="'transfer-switch-' . $method['id']" action="settlement_destination" dialog />
                                <label class="switcher" for="method-status{{$method['id']}}">
                                    <input
                                        class="switcher_input custom-modal-plugin"
                                        type="checkbox" value="1" name="status"
                                        id="method-status{{$method['id']}}"
                                        {{ $method->status == 1 ? 'checked':'' }}
                                        data-modal-type="input-change-form"
                                        data-modal-form="#method-status{{$method['id']}}-form"
                                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/offline-payment.png') }}"
                                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/offline-payment.png') }}"
                                        data-on-title = "{{translate('Turn_ON') }} {{$method['method_name'] }} {{ translate('Payment_Methods') }}"
                                        data-off-title = "{{translate('Turn_Off') }} {{$method['method_name'] }} {{ translate('Payment_Methods') }}"
                                        data-on-message = "<p>{{translate('if_enabled_customers_can_pay_through_different_payment_methods_outside_your_system')}}</p>"
                                        data-off-message = "<p>{{translate('if_disabled_customers_can_only_pay_through_the_system_supported_payment_methods')}}</p>"
                                        data-on-button-text="{{ translate('turn_on') }}"
                                        data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <label class="k-transfer__state" for="method-status{{$method['id']}}">{{ $method->status == 1 ? translate('shown_to_customers') : translate('hidden_from_customers') }}</label>
                            <a class="k-round" href="{{route('admin.third-party.offline-payment-method.update', ['id'=>$method->id])}}" aria-label="{{ translate('Edit') }} {{ $method->method_name }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="17" /></a>
                            <button type="button" class="k-round delete-data" data-id="delete-method-name-{{ $method->id }}" aria-label="{{ translate('delete') }} {{ $method->method_name }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="17" /></button>
                            <form action="{{route('admin.third-party.offline-payment-method.delete')}}" method="post" id="delete-method-name-{{ $method->id }}">
                                @csrf
                                <input type="hidden" value="{{ $method->id }}" name="id" required>
                                <x-k.step-up :id="'transfer-delete-' . $method->id" action="settlement_destination" dialog />
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($methods->count() > 0)
                <div class="k-transfers__pages">{{ $methods->links() }}</div>
            @endif
            @if ($methods->count() <= 0)
                @if ($howMany['all'] > 0)
                    <x-k.empty scene="search_none" :title="translate('no_account_of_this_kind')" :text="$kept ? translate('try_another_name') : null">
                        <x-slot:action><a href="{{ route('admin.third-party.offline-payment-method.index') }}" class="k-btn k-btn--secondary">{{ translate('all') }}</a></x-slot:action>
                    </x-k.empty>
                @else
                    <x-k.empty scene="receipt" :title="translate('no_payment_method_list')" :text="translate('write_the_account_customers_transfer_to')">
                        <x-slot:action><a href="{{route('admin.third-party.offline-payment-method.add')}}" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" />{{ translate('add_new_method') }}</a></x-slot:action>
                    </x-k.empty>
                @endif
            @endif
        </section>
    </div>
    @include("layouts.admin.partials.offcanvas._offline-payment-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path:'public/assets/backend/admin/js/third-party/offline-payment.js') }}"></script>
@endpush
