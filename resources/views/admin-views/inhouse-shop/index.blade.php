@use('Carbon\Carbon')
@extends('layouts.admin.app')

@section('title', translate('Inhouse_Shop'))

@section('content')
    @php
        $isOnHoliday = (bool) checkVendorAbility(type: 'inhouse', status: 'vacation_status');
        $state = $temporaryClose['status'] == 1 ? 'closed' : ($isOnHoliday ? 'holiday' : 'open');
        $hasDays = ($vacation['vacation_start_date'] ?? null) && ($vacation['vacation_end_date'] ?? null);
        $dayOf = fn (string $day): string => Carbon::parse($day)->translatedFormat('j F Y');
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Inhouse_Shop')">
            <x-slot:actions>
                <x-k.button :href="route('vendor-shop', ['slug'=> getInHouseShopConfig(key:'slug')])" target="_blank" icon="external">{{ translate('Visit_Shop') }}</x-k.button>
                <x-k.button :href="route('admin.business-settings.inhouse-shop') . '?action=edit'" variant="primary" icon="edit">{{ translate('Edit_Information') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.inhouse-shop._inhouse-shop-menu')

        <section class="k-pane k-night k-stage k-street">
            @include('admin-views.inhouse-shop.partials._front', ['state' => $state, 'editing' => false])

            <div class="k-street__walk">
                <div class="k-street__said">
                    @if ($vacation['status'] != 1 && $temporaryClose['status'] != 1)
                        <h2>{{ translate('the_shop_is_open_and_sells') }}</h2>
                    @endif
                    @if ($temporaryClose['status'] == 1)
                        <h2>{{ translate('the_shop_is_closed_and_nobody_can_order') }}</h2>
                        <p>{{ translate('it_stays_so_until_you_open_it_again') }}</p>
                    @endif
                    @if ($vacation['status'] == 1 && date('Y-m-d') >= $vacation['vacation_start_date'] && date('Y-m-d') <= $vacation['vacation_end_date'])
                        <h2>{{ translate('the_shop_is_on_holiday') }}</h2>
                        <p>{{ translate('until') }}: <b>{{ $dayOf($vacation['vacation_end_date']) }}</b></p>
                    @elseif ($state === 'holiday')
                        <h2>{{ translate('the_shop_is_on_holiday') }}</h2>
                        <p>{{ $hasDays && $vacation['vacation_duration_type'] !== 'until_change' ? translate('until') . ': ' . $dayOf($vacation['vacation_end_date']) : translate('until_you_end_it') }}</p>
                    @elseif ($vacation['status'] == 1 && $state === 'open')
                        <h2>{{ translate('the_shop_is_open_and_sells') }}</h2>
                        @if ($hasDays && now()->lt($vacation['vacation_start_date']))
                            <p>{{ translate('it_goes_on_holiday_on') }}: <b>{{ $dayOf($vacation['vacation_start_date']) }}</b></p>
                        @endif
                    @endif
                    @if ($state === 'holiday' && !empty($vacation['vacation_note']))
                        <p><bdi>{{ $vacation['vacation_note'] }}</bdi></p>
                    @endif
                </div>

                <div class="k-street__do">
                    <form action="{{ route('admin.business-settings.inhouse-shop-temporary-close') }}" method="post"
                        id="shop-availability-status-form" class="no-reload-form k-street__switch">
                        @csrf
                        <x-k.step-up id="shop-availability" action="store_switch" form="shop-availability-status-form" dialog />
                        <label for="shop-availability-status">{{ translate('Store_Availability') }}</label>
                        <label class="switcher" for="shop-availability-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1"
                                name="status" id="shop-availability-status"
                                {{ $temporaryClose['status'] == 0 ? 'checked' : '' }}
                                data-modal-type="input-change-form"
                                data-modal-form="#shop-availability-status-form"
                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/store-temporary-close-off.png') }}"
                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/store-temporary-close-on.png') }}"
                                data-on-title="{{ translate('Are_you_sure_to_turn_on_the_Store_Availability_status') }}?"
                                data-off-title="{{ translate('Are_you_sure_to_turn_off_the_Store_Availability_status') }}?"
                                data-on-message="<p>{{ translate('If_you_turn_on_this_option_your_store_will_be_available_from_the_customer_app_and_website') }}.</p>"
                                data-off-message="<p>{{ translate('If_you_turn_off_this_option_your_store_will_be_temporarily_close_from_the_customer_app_and_website') }}.</p>"
                                data-on-button-text="{{ translate('Turn_On') }}"
                                data-off-button-text="{{ translate('Turn_Off') }}">
                            <span class="switcher_control"></span>
                        </label>
                    </form>
                    <x-k.button data-bs-toggle="offcanvas" data-bs-target="#offcanvasVacationMode" icon="calendar">{{ $vacation['status'] == 1 ? translate('change_the_holiday') : translate('plan_a_holiday') }}</x-k.button>
                </div>
            </div>
        </section>

        <dl class="k-street__facts">
            <div><dt>{{ translate('Total_Products') }}</dt><dd class="k-num">{{ number_format($totalProducts) }}</dd></div>
            <div><dt>{{ translate('Total_Orders') }}</dt><dd class="k-num">{{ number_format($totalOrders) }}</dd></div>
            <div><dt>{{ translate('Total_Reviews') }}</dt><dd class="k-num">{{ number_format($totalReviews) }}</dd></div>
            <div><dt>{{ translate('Contact') }}</dt><dd><span class="k-num" dir="ltr">{{ getInHouseShopConfig('contact') }}</span></dd></div>
            <div><dt>{{ translate('in_the_street_since') }}</dt><dd>{{ $shop['created_at'] ? $dayOf($shop['created_at']) : '' }}</dd></div>
        </dl>

        @include('admin-views.inhouse-shop._vacation-mode-offcanvas')
    </div>

    @include('layouts.admin.partials.offcanvas._inhouse-shop-setup')
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/inhouse-shop.js') }}"></script>
@endpush
