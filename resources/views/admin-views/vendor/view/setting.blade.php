@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php
        $own = $seller['sales_commission_percentage'];
        $platform = (float) getWebConfig(name: 'sales_commission');
    @endphp
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'setting'])

        <div class="k-rules">
            <form action="{{ route('admin.vendors.sales-commission-update',['id'=>$seller['id']]) }}" method="post" id="update-setting-form-0" class="k-rule" data-k-rule>
                @csrf
                <i class="k-rule__coin" data-k-coin data-k-platform="{{ $platform }}" style="--k-share: {{ (float) ($own ?? $platform) }}" aria-hidden="true"></i>
                <div class="k-rule__said">
                    <h2>{{ translate('sales_commission') }}</h2>
                    <p class="k-rule__line" data-k-when-on @if ($own === null) hidden @endif><label for="commission">{{ translate('of_every_sale_the_platform_keeps') }}</label>
                        <span dir="ltr"><input type="number" name="commission" id="commission" class="k-num" value="{{ $own !== null ? (float) $own : ($platform ?: '') }}" min="0" max="100" step="any" inputmode="decimal" required><b>%</b></span></p>
                    <p class="k-rule__line" data-k-when-off @if ($own !== null) hidden @endif>{{ translate('the_rate_of_the_platform_counts') }} <b class="k-num">{{ percentInFigures(figure: $platform) }}</b></p>
                    <small>{{ translate('without_its_own_rate_the_one_of_the_platform_counts') }}</small>
                    <x-k.step-up id="seller-commission" action="commission_rate" class="mt-2" />
                </div>
                <div class="k-rule__do">
                    <label class="switcher" for="commission-status">
                       <input
                       class="switcher_input custom-modal-plugin"
                       type="checkbox" value="1" name="commission_status"
                       id="commission-status" aria-label="{{ translate('its_own_commission') }}"
                       {{ $seller['sales_commission_percentage'] != null ? 'checked':'' }}
                       data-modal-type="input-change"
                       data-modal-form="#update-setting-form-0"
                       data-on-title="{{ asked(translate('want_to_Turn_ON_Sales_Commission_For_This_Vendor')) }}"
                       data-off-title="{{ asked(translate('want_to_Turn_OFF_Sales_Commission_For_This_Vendor')) }}"
                       data-on-message="<p>{{translate('if_sales_commission_is_enabled_here_the_this_commission_will_be_applied')}}</p>"
                       data-off-message="<p>{{translate('if_sales_commission_is_disabled_here_the_system_default_commission_will_be_applied')}}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                       <span class="switcher_control"></span>
                       </label>
                    <x-k.button variant="primary" type="submit">{{translate('save')}}</x-k.button>
                </div>
            </form>

            <form action="{{ route('admin.vendors.update-setting',['id'=>$seller['id']]) }}" method="post" id="update-setting-form-1" class="k-rule" data-k-rule>
                @csrf
                <i class="k-rule__bill" aria-hidden="true"><b data-k-stamp>{{ $seller['gst'] }}</b></i>
                <div class="k-rule__said">
                    <h2>{{ translate('GST_Number') }}</h2>
                    <p class="k-rule__line" data-k-when-on @if ($seller['gst'] === null) hidden @endif><label for="gst">{{ translate('on_its_invoices_stands_the_number') }}</label>
                        <input type="text" name="gst" id="gst" class="is-long" dir="ltr" value="{{$seller['gst']}}"></p>
                    <p class="k-rule__line" data-k-when-off @if ($seller['gst'] !== null) hidden @endif>{{ translate('its_invoices_name_no_tax_number') }}</p>
                </div>
                <div class="k-rule__do">
                    <label class="switcher" for="gst-status">
                       <input
                       class="switcher_input custom-modal-plugin"
                       type="checkbox" value="1" name="gst_status"
                       id="gst-status" aria-label="{{ translate('GST_Number') }}"
                       {{ $seller['gst'] !=null ? 'checked':'' }}
                       data-modal-type="input-change"
                       data-modal-form="#update-setting-form-1"
                       data-on-title="{{ asked(translate('want_to_Turn_ON_GST_Number_For_This_Vendor')) }}"
                       data-off-title="{{ asked(translate('want_to_Turn_OFF_GST_Number_For_This_Vendor')) }}"
                       data-on-message="<p>{{translate('if_GST_number_is_enabled_here_it_will_be_show_in_invoice')}}</p>"
                       data-off-message="<p>{{translate('if_GST_number_is_disabled_here_it_will_not_show_in_invoice')}}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                       <span class="switcher_control"></span>
                       </label>
                    <x-k.button variant="primary" type="submit">{{translate('save')}}</x-k.button>
                </div>
            </form>

            <form action="{{ route('admin.vendors.update-setting',['id'=>$seller['id']]) }}" method="post" id="update-setting-form-2" class="k-rule" data-k-rule>
                @csrf
                <input type="hidden" name="seller_pos_update" value="1">
                <i class="k-rule__till" aria-hidden="true"><x-k.icon name="cash" :size="34" /></i>
                <div class="k-rule__said">
                    <h2>{{ translate('vendor_POS') }}</h2>
                    <p class="k-rule__line" data-k-when-on @if ($seller['pos_status'] != 1) hidden @endif>{{ translate('it_may_sell_at_its_own_till') }}</p>
                    <p class="k-rule__line" data-k-when-off @if ($seller['pos_status'] == 1) hidden @endif>{{ translate('it_may_not_sell_at_a_till') }}</p>
                    <small>{{ translate('on_the_website_and_in_the_app_of_vendors') }}</small>
                </div>
                <div class="k-rule__do">
                    <label class="switcher" for="seller-pos">
                       <input
                       class="switcher_input custom-modal-plugin"
                       type="checkbox" value="1" name="seller_pos"
                       id="seller-pos" aria-label="{{ translate('vendor_POS_permission') }}"
                       {{ $seller['pos_status'] == 1 ? 'checked':'' }}
                       data-modal-type="input-change"
                       data-modal-form="#update-setting-form-2"
                       data-on-title="{{ asked(translate('want_to_Turn_ON_POS_For_This_Vendor')) }}"
                       data-off-title="{{ asked(translate('want_to_Turn_OFF_POS_For_This_Vendor')) }}"
                       data-on-message="<p>{{translate('if_enabled_this_vendor_can_access_POS_from_the_website_and_vendor_app')}}</p>"
                       data-off-message="<p>{{translate('if_disabled_this_vendor_cannot_access_POS_from_the_website_and_vendor_app')}}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                       <span class="switcher_control"></span>
                       </label>
                    <x-k.button variant="primary" type="submit">{{translate('save')}}</x-k.button>
                </div>
            </form>
            @if ($maySayWhere)
                <form action="{{ route('admin.accounting.odoo.taxes.who.seat', $seller['id']) }}" method="post" class="k-rule">
                    @csrf
                    <i class="k-rule__till" aria-hidden="true"><x-k.icon name="pin" :size="34" /></i>
                    <div class="k-rule__said">
                        <h2><label for="seat-country">{{ translate('tax_country_of_the_seller') }}</label></h2>
                        <p class="k-rule__line"><input type="text" name="seat_country" id="seat-country" dir="ltr" maxlength="2" pattern="[A-Z]{2}" value="{{ old('seat_country', $seat) }}"></p>
                        <small>{{ translate('tax_country_of_the_supplier_help') }}</small>
                    </div>
                    <div class="k-rule__do"><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></div>
                </form>
            @endif
        </div>
    </div>
@endsection
