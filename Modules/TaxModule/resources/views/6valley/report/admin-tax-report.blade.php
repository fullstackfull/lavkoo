@extends('layouts.admin.app')

@section('title', translate('Admin_Tax_Report'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Admin_Tax_Report')"
            :subtitle="count($reportList) > 0 ? $startDate->translatedFormat('j F Y') . ' – ' . $endDate->translatedFormat('j F Y') : translate('the_tax_owed_on_what_the_platform_itself_earned')">
            @if(count($reportList) > 0)
                <x-slot:actions>
                    <div class="dropdown">
                        <x-k.button icon="download" data-bs-toggle="dropdown" aria-expanded="false">{{ translate('Export') }}</x-k.button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('admin.report.adminTaxReportExport',['export_type' => 'excel', request()->getQueryString()]) }}">{{ translate('Excel') }}</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.report.adminTaxReportExport',['export_type' => 'csv', request()->getQueryString()]) }}">{{ translate('CSV') }}</a></li>
                        </ul>
                    </div>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <div class="k-owed">
            <form action="{{ route('admin.report.get-tax-report') }}" method="get" class="generate-tax-report-form k-pane k-sheet k-owed__ask">
                <x-k.field :label="translate('Date_Range_Type')" for="date_range_type">
                    <select class="form-select" name="date_range_type" id="date_range_type">
                        <option value="this_fiscal_year"
                            {{ $date_range_type == 'this_fiscal_year' ? 'selected' : '' }}>
                            {{ translate('This_Fiscal_Year') }}
                        </option>
                        <option value="custom" {{ $date_range_type == 'custom' ? 'selected' : '' }}>
                            {{ translate('Custom') }}
                        </option>
                    </select>
                    <x-k.choose for="date_range_type" look="words" :label="translate('Date_Range_Type')">
                        <x-k.choice value="this_fiscal_year">{{ translate('This_Fiscal_Year') }}</x-k.choice>
                        <x-k.choice value="custom">{{ translate('Custom') }}</x-k.choice>
                    </x-k.choose>
                </x-k.field>
                <div class="{{ $date_range_type == 'custom' ? '' : 'd-none' }}" id="date_range">
                    <x-k.field :label="translate('Date_Range')" for="date_range_inputs">
                        @if(!empty(request('dates')))
                            <input type="text" id="date_range_inputs" class="js-daterangepicker_till_current form-control" name="dates" dir="ltr" autocomplete="off"
                                   value="{{ $startDate?->format('m/d/Y') }} - {{ $endDate?->format('m/d/Y') }}">
                        @else
                            <input type="text" id="date_range_inputs" class="js-daterangepicker_till_current form-control" name="dates" dir="ltr" autocomplete="off">
                        @endif
                    </x-k.field>
                </div>
                <x-k.field :label="translate('select_how_to_calculate_tax')" for="calculate_tax_on">
                    <select class="form-select" id="calculate_tax_on"
                            name="calculate_tax_on">
                        <option {{ $calculate_tax_on == 'all_source' ? 'selected' : '' }}
                                value="all_source" data-target=".same_tax_for_all_content">
                            {{ translate('Same_Tax_for_All_Income_Source') }}
                        </option>
                        <option {{ $calculate_tax_on == 'individual_source' ? 'selected' : '' }}
                                value="individual_source" data-target=".diff_tax_for_diff_content">
                            {{ translate('Different_Tax_for_Different_Income_Source') }}
                        </option>
                    </select>
                    <x-k.choose for="calculate_tax_on" look="words" :label="translate('select_how_to_calculate_tax')">
                        <x-k.choice value="all_source">{{ translate('Same_Tax_for_All_Income_Source') }}</x-k.choice>
                        <x-k.choice value="individual_source">{{ translate('Different_Tax_for_Different_Income_Source') }}</x-k.choice>
                    </x-k.choose>
                </x-k.field>

                <div class="same_tax_for_all_content {{ $calculate_tax_on == 'individual_source' ? 'd-none' : '' }}">
                    <x-k.field :label="translate('Select_Tax_Rate')" for="tax_rate">
                        <select class="custom-select multiple-select2 form-control" id="tax_rate"
                                name="tax_rate[]" multiple="multiple"
                                data-placeholder="{{ translate('type_&_Select_Vat/Tax_Rate') }}">
                            <option value="all" {{ in_array('all', request('tax_rate', [])) ? 'selected' : '' }}>{{ translate('All') }}</option>
                            @foreach($selectedTax['tax_rate'] as $taxVat)
                                <option value="{{ $taxVat->id }}" {{ in_array($taxVat->id, request('tax_rate', [])) ? 'selected' : '' }}>
                                    {{ $taxVat->name }}
                                    ({{ $taxVat->tax_rate }}%)
                                </option>
                            @endforeach
                        </select>
                    </x-k.field>
                </div>
                <div class="diff_tax_for_diff_content {{ $calculate_tax_on == 'individual_source' ? '' : 'd-none' }}"
                     id="calculate_commission_tax">
                    <x-k.field :label="translate('Tax_On_Order_Commission')" for="tax_on_order_commission" required>
                        <select class="custom-select multiple-select2 form-control" id="tax_on_order_commission"
                                name="tax_on_order_commission[]" multiple="multiple"
                                data-placeholder="{{ translate('type_&_Select_Vat/Tax_Rate') }}">
                            @foreach($selectedTax['tax_rate'] as $taxVat)
                                <option value="{{ $taxVat->id }}" {{ in_array($taxVat->id, request('tax_on_order_commission', [])) ? 'selected' : '' }}>
                                    {{ $taxVat->name }}
                                    ({{ $taxVat->tax_rate }}%)
                                </option>
                            @endforeach
                        </select>
                    </x-k.field>
                </div>
                <div class="diff_tax_for_diff_content {{ $calculate_tax_on == 'individual_source' ? '' : 'd-none' }}">
                    <x-k.field :label="translate('tax_On_Delivery_Charge')" for="tax_on_delivery_charge_commission">
                        <select class="custom-select multiple-select2 form-control" id="tax_on_delivery_charge_commission"
                                name="tax_on_delivery_charge_commission[]" multiple="multiple"
                                data-placeholder="{{ translate('type_&_Select_Vat/Tax_Rate') }}">
                            @foreach($selectedTax['tax_rate'] as $taxVat)
                                <option value="{{ $taxVat->id }}" {{ in_array($taxVat->id, request('tax_on_delivery_charge_commission', [])) ? 'selected' : '' }}>
                                    {{ $taxVat->name }}
                                    ({{ $taxVat->tax_rate }}%)
                                </option>
                            @endforeach
                        </select>
                    </x-k.field>
                </div>

                <div class="k-owed__do">
                    <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
                    <x-k.button type="submit" variant="primary" class="tax_report_action">{{ translate('work_out_the_tax') }}</x-k.button>
                </div>
            </form>

            <section class="k-pane k-night k-stage k-owed__stage" aria-label="{{ translate('Tax_Report_List') }}">
                @forelse ($receipts as $receipt)
                    <article class="k-slip k-slip--owed">
                        <header>
                            <p><span>{{ translate('Total_Income') }}</span><b class="k-num">{{ $receipt['income'] }}</b></p>
                            <p class="is-tax"><span>{{ translate('Total_Tax') }}</span><b class="k-num">{{ $receipt['tax'] }}</b></p>
                        </header>
                        @foreach ($receipt['lines'] as $line)
                            <p><a target="_blank" data-k-tip="{{ translate('the_orders_behind_it') }}"
                                  href="{{ route('admin.report.getTaxDetails', ['source' => $line['type'], 'totalTaxAmount'=> $reportList[$loop->index]['amount'][0]['amount'] ?? 0, request()->getQueryString()]) }}">{{ translate($line['type']) }}</a><b class="k-num">{{ $line['income'] }}</b></p>
                            <p class="is-of"><span>{{ translate('its_tax') }} ({{ $line['rate'] }}%)</span><b class="k-num">{{ $line['tax'] }}</b></p>
                            <ul @if (count($line['taxes']) < 2) hidden @endif>
                                @foreach ($line['taxes'] as $taxItem)
                                    <li><span dir="auto">{{ $taxItem['name'] }} ({{ $taxItem['rate'] }}%)</span><b class="k-num">{{ $taxItem['amount'] }}</b></li>
                                @endforeach
                            </ul>
                        @endforeach
                    </article>
                @empty
                    <x-k.empty scene="receipt" :title="translate('no_tax_report_generated')" :text="translate('to_generate_your_tax_report_please_select_&_input_above_field_and_submit_for_the_result.')" />
                @endforelse
            </section>
        </div>
    </div>
@endsection

@push('script')
    <script>
        'use strict';

        $(document).ready(function () {
            function selectCalcTax() {
                $('.same_tax_for_all_content, .diff_tax_for_diff_content').addClass('d-none');

                let targetSelector = $('#calculate_tax_on option:selected').data('target');
                if (targetSelector) {
                    $(targetSelector).removeClass('d-none');
                }

                if ($('#date_range_type').val()?.toString() === 'custom') {
                    $('#date_range').removeClass('d-none');
                } else {
                    $('#date_range').addClass('d-none');
                }

                actionBtnDisable();
            }

            function actionBtnDisable() {
                const $submitBtn = $('.tax_report_action');
                $submitBtn.prop('disabled', true);

                let selectedVal = null;
                if (!$('.same_tax_for_all_content').hasClass('d-none')) {
                    selectedVal = $('#tax_rate').val();
                } else if (!$('.diff_tax_for_diff_content').hasClass('d-none')) {
                    selectedVal = $('#tax_on_order_commission').val();
                }

                if (selectedVal && selectedVal.length > 0) {
                    $submitBtn.prop('disabled', false);
                }
            }

            selectCalcTax();
            actionBtnDisable();

            $('#date_range_type').on('change', selectCalcTax);
            $('#calculate_tax_on').on('change', selectCalcTax);
            $('#tax_rate, #tax_on_order_commission').on('change', actionBtnDisable);
            $('.generate-tax-report-form button[type="reset"]').on('click', () => {
                setTimeout(selectCalcTax, 100);
                setTimeout(actionBtnDisable, 100);
            });
        });

    </script>
@endpush
