@use('App\Services\Reports\ReportWindow')
<div class="card remove-card-shadow h-100">
    <div class="card-body p-3 p-sm-4">
        <div class="row g-2 d-flex align-items-center justify-content-between">
            <h3 class="text-capitalize">
                {{ translate($title) }}
            </h3>
            @isset($average)
                <h5>
                    <span>{{ translate('average_Earning_Value') }} :</span>
                    <span>{{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: array_sum($chartEarningStatistics)/count($chartEarningStatistics)), currencyCode: getCurrencyCode()) }}</span>
                </h5>
            @endisset
        </div>
        <div id="apex-line-chart"></div>
    </div>
</div>
<span id="statistics-data" data-statistics-title="{{translate($statisticsTitle)}}"
      data-statistics-value="{{json_encode($statisticsValue)}}" data-label="{{ json_encode($label) }}"></span>
<input name="dateType" value="{{ ReportWindow::typeAsked(request()) }}" data-count="{{count($label)}}"
       data-start="{{(ReportWindow::dayOf(requestString('from')) ?? now())->format('d')}}"
       data-end="{{(ReportWindow::dayOf(requestString('to')) ?? now())->format('d')}}"
       data-from="{{(ReportWindow::dayOf(requestString('from')) ?? now())->format('m')}}"
       data-to="{{(ReportWindow::dayOf(requestString('to')) ?? now())->format('m')}}" hidden>
<input name="currency_symbol_show_status" id="get-currency-status" value="{{!(isset($getCurrency)&& !$getCurrency) }}" hidden>
