@extends('layouts.admin.app')

@section('title', translate('Setup_Vat/Tax_Calculation'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Setup_Vat/Tax_Calculation')" :subtitle="translate('one_example_receipt_shows_what_each_answer_changes')" />

        <section @class(['k-pane k-taxed', 'is-off' => $systemTaxVat?->is_active != 1])>
            <div>
                <h2>{{ $systemTaxVat?->is_active == 1 ? translate('tax_is_counted_on_every_order') : translate('no_order_carries_a_tax_now') }}</h2>
                <p>{{ translate('To_active_Vat/Tax_calculation_turn_on_the_status.') }}</p>
                @if ($marketsOfTheSetup !== [])
                    <p class="k-slips__where">{{ translate('it_holds_for') }}:
                        @foreach ($marketsOfTheSetup as $market)
                            <span><x-k.flag :market="$market" /> {{ App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</span>
                        @endforeach
                    </p>
                    <p>{{ translate('each_other_market_has_a_tax_of_its_own_and_one_without_it_carries_none') }}</p>
                @endif
            </div>
            <form action="{{ route('admin.vat-tax.systemTaxVatVendorStatus', $systemTaxVat?->id) }}"
                  method="post"
                  id="vat-tax-{{$systemTaxVat?->id }}-status-form">
                @csrf
                <input type="hidden" name="id" value="{{ $systemTaxVat?->id }}">
                <input type="hidden" name="tax_payer" value="vendor">
                <label class="switcher" for="vat-tax-{{ $systemTaxVat?->id }}-status">
                    <input
                        class="switcher_input custom-modal-plugin"
                        type="checkbox" value="1" name="is_active"
                        id="vat-tax-{{ $systemTaxVat?->id }}-status" aria-label="{{ translate('Allow_Vat/Tax_calculation_for_vendor') }}"
                        {{ $systemTaxVat?->is_active == 1 ? 'checked' : '' }}
                        data-modal-type="input-change-form"
                        data-modal-form="#vat-tax-{{ $systemTaxVat?->id }}-status-form"
                        data-on-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-on.svg') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-off.svg') }}"
                        data-on-title="{{ translate('want_to_Turn_ON_the_status') }}"
                        data-off-title="{{ translate('want_to_Turn_OFF_the_status') }}"
                        data-on-message="<p>{{ translate('do_you_want_to_turn_on_the_vat_status_from_your_system').' '.translate('it_will_effect_on_tax_calculation_&_report') }}</p>"
                        data-off-message="<p>{{ translate('do_you_want_to_turn_off_the_vat_status_from_your_system').' '.translate('it_will_effect_on_tax_calculation_&_report') }}</p>">
                    <span class="switcher_control"></span>
                </label>
            </form>
        </section>

        <div class="{{ $systemTaxVat?->is_active == 1 ? '' : 'disabled' }}">
            <form action="{{ route('admin.vat-tax.systemTaxVatStore') }}" method="post" class="setup-vat-tax-config-form" data-k-till-receipt>
                <x-k.bench>
                    <div class="k-pane k-sheet">
                        @csrf
                        <input type="hidden" name="country_code" value="{{ $country_code ?? ($systemTaxVat?->country_code ?? null) }}">
                        <input type="hidden" name="id" value="{{ $systemTaxVat?->id }}">

                        <x-k.part :title="translate('what_the_price_on_a_product_holds')">
                            <div class="k-choices k-taxed__two">
                                <div class="k-choice">
                                    <input class="form-check-input" type="radio"
                                           name="tax_status" id="include_product_price" value="include"
                                        {{ !$systemTaxVat || $systemTaxVat?->is_included == 1 ? 'checked' : '' }}>
                                    <label for="include_product_price">{{ translate('calculate_VAT_include_product_price') }}</label>
                                    <p>{{ translate('By_selecting_this_option_VAT_is_included_in_the_product_price.') }}</p>
                                </div>
                                <div class="k-choice">
                                    <input class="form-check-input" type="radio"
                                           value="exclude" name="tax_status" id="exclude_product_price"
                                        {{ $systemTaxVat && $systemTaxVat?->is_included == 0 ? 'checked' : '' }}
                                    >
                                    <label for="exclude_product_price">{{ translate('calculate_VAT_exclude_product_price') }}</label>
                                    <p>{{ translate('VAT_is_added_on_top_of_the_item_price._Use_this_option_to_apply_the_VAT_type.') }}</p>
                                </div>
                            </div>
                        </x-k.part>

                        <div class="exclude_product_price_details {{ !$systemTaxVat || $systemTaxVat?->is_included == 1 ? 'disabled' : '' }}">
                            <x-k.part :title="translate('where_the_rate_is_read_from')">
                                <x-k.field :label="translate('Select_Vat_Type')" for="select_vat_type" required>
                                    <select class="form-select" id="select_vat_type" name="tax_type">
                                        @php($tax_calculate_on = $tax_payer == 'vendor' ? 'tax_calculate_on' : 'tax_calculate_on_' . $tax_payer)
                                        @php($taxTypes = isset($systemData[$tax_calculate_on]) ? $systemData[$tax_calculate_on] : ['order_wise', 'product_wise', 'category_wise'])
                                        @foreach ($taxTypes as $item)
                                            <option {{ $systemTaxVat?->tax_type == $item ? 'selected' : '' }} value="{{ $item }}" data-target=".{{ $item }}_content">
                                                {{ translate($item) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-k.choose for="select_vat_type" look="words" :label="translate('Select_Vat_Type')">
                                        @foreach ($taxTypes as $item)
                                            <x-k.choice :value="$item">{{ translate($item) }}</x-k.choice>
                                        @endforeach
                                    </x-k.choose>
                                </x-k.field>

                                <div class="order_wise_content {{ !$systemTaxVat || in_array($systemTaxVat?->tax_type, ['order_wise']) ? '' : 'd-none' }}">
                                    <x-k.field :label="translate('Select_Vat_Rate')" for="order-taxes" required>
                                        <select class="custom-select multiple-select2" name="tax_ids[]" id="order-taxes" multiple="multiple"
                                                data-placeholder="{{ translate('type_&_select_vat_rate') }}"
                                            {{ in_array($systemTaxVat?->tax_type, ['order_wise']) ? 'selected' : '' }}
                                        >
                                            <option></option>
                                            @foreach ($taxVats as $taxVat)
                                                <option data-k-rate="{{ $taxVat->tax_rate }}"
                                                    {{ in_array($taxVat->id, $systemTaxVat?->tax_ids ?? []) ? 'selected' : '' }}
                                                    value="{{ $taxVat->id }}"> {{ $taxVat->name }}
                                                    ({{ $taxVat->tax_rate }}%)
                                                </option>
                                            @endforeach
                                        </select>
                                    </x-k.field>
                                </div>
                                <div class="category_wise_content k-taxed__told {{ $systemTaxVat?->tax_type == 'category_wise' ? '' : 'd-none' }}">
                                    <p>{{ translate('please_specify_the_vat_rate_while_creating_a_category_from') }}
                                        <a href="{{ route('admin.category.view') }}" target="_blank">{{ translate('Category_List') }}</a>
                                        {{ translate('if_you_already_created_category_without_vat_then_go_to_category_edit_&_update_vat.') }}</p>
                                </div>
                                <div class="product_wise_content k-taxed__told {{ $systemTaxVat?->tax_type == 'product_wise' ? '' : 'd-none' }}">
                                    <p>{{ translate('please_specify_the_vat/tax_rate_while_creating_a_item_from') }}
                                        <a href="{{ route('admin.products.list', ['in-house']) }}" target="_blank">{{ translate('In_House_Product_list.') }}</a>
                                        {{ translate('if_you_already_created_product_without_tax_then_go_to_edit_product_and_update_tax.') }}</p>
                                    <p class="is-warning">{{ translate('vendors_will_have_control_to_setup_the_taxes_of_their_products.') }}</p>
                                </div>
                            </x-k.part>
                        </div>

                        @php($additional_tax = $tax_payer == 'vendor' ? 'additional_tax' : 'additional_tax_' . $tax_payer)
                        @if (isset($systemData[$additional_tax]))
                            <div class="exclude_product_price_details">
                                <x-k.part :title="translate('Additional_Setup')" :lead="translate('here_you_can_setup_vat_for_additional_charges.')">
                                    @foreach ($systemData[$additional_tax] as $item)
                                        @php($additionalData = $systemTaxVat?->additionalData?->where('name', $item)->first())
                                        <div class="k-taxed__more">
                                            <x-k.line :label="translate($item)" for="services__charge_{{ $item }}" kind="switch">
                                                <label class="switcher" for="services__charge_{{ $item }}">
                                                    <input type="checkbox" class="switcher_input" value="1"
                                                           name="additional_status[{{ $item }}]"
                                                           id="services__charge_{{ $item }}"
                                                        {{ $additionalData?->is_active ? 'checked' : '' }}>
                                                    <span class="switcher_control"></span>
                                                </label>
                                            </x-k.line>
                                            <select class="custom-select multiple-select2" multiple="multiple"
                                                    data-placeholder="{{ translate('type_&_select_vat_rate') }}"
                                                    id="additional_charge_{{ $item }}" aria-label="{{ translate($item) }}"
                                                    name="additional[{{ $item }}][]">
                                                <option></option>
                                                @foreach ($taxVats as $taxVat)
                                                    <option data-k-rate="{{ $taxVat->tax_rate }}" {{ in_array($taxVat->id, $additionalData?->tax_ids ?? []) ? 'selected' : '' }}
                                                        value="{{ $taxVat->id }}">
                                                        {{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endforeach
                                </x-k.part>
                            </div>
                        @endif

                        <x-k.save>
                            <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
                            <x-k.button type="submit" variant="primary">{{ translate('Save information') }}</x-k.button>
                        </x-k.save>
                    </div>

                    <x-slot:side>
                        <x-k.look :title="translate('an_example_receipt')">
                            <div class="k-slip k-slip--long" data-k-receipt
                                 data-k-held="{{ translate('tax_is_held_in_the_prices') }}" data-k-own="{{ translate('each_product_with_its_own_rate') }}" data-k-shelf="{{ translate('each_section_with_its_own_rate') }}">
                                <p><span>{{ translate('a_serum') }}</span><b class="k-num">120</b></p>
                                <p><span>{{ translate('a_lipstick') }}</span><b class="k-num">80</b></p>
                                <p data-k-of="goods" class="is-tax"><span></span><b class="k-num"></b></p>
                                <p><span>{{ translate('the_delivery') }}</span><b class="k-num">20</b></p>
                                <p data-k-of="delivery" class="is-tax"><span>{{ translate('tax_on_delivery_charge') }}</span><b class="k-num"></b></p>
                                <p class="is-sum"><span>{{ translate('what_is_paid') }}</span><b class="k-num" data-k-of="sum"></b></p>
                            </div>
                        </x-k.look>
                    </x-slot:side>
                </x-k.bench>
            </form>
        </div>
    </div>

    @include("taxmodule::6valley.offcanvas._setup-vat-tax-calculation")
@endsection

@push('script')
    <script>
        'use strict';
        $(document).ready(function () {
            function toggleVatCalcOption() {
                if ($('#exclude_product_price').prop('checked')) {
                    $('.exclude_product_price_details').removeClass('disabled');
                } else {
                    $('.exclude_product_price_details').addClass('disabled');
                }
            }

            function selectVatType() {
                $('.order_wise_content, .category_wise_content, .product_wise_content').addClass('d-none');

                let $selectedOption = $('#select_vat_type option:selected');
                let targetSelector = $selectedOption.data('target');

                if (targetSelector) {
                    $(targetSelector).removeClass('d-none');
                }
            }

            toggleVatCalcOption();
            selectVatType();

            $('#exclude_product_price, #include_product_price').on('change', toggleVatCalcOption);
            $('#select_vat_type').on('change', selectVatType);

            $('.setup-vat-tax-config-form').on('reset', function () {
                requestAnimationFrame(() => {
                    toggleVatCalcOption();
                    selectVatType();
                });
            });
        });

    </script>
@endpush
