{{-- Profit lines grouped by sales channel or by provider, estimated and actual apart. Expects $title, $lines (list<ProfitLine>) and $kind ('channel' or 'provider'). --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
<div class="k-made-by__part" id="made-by-{{ $kind }}">
    <h2 class="k-title">{{ $title }}</h2>
    @if ($lines === [])
        <x-k.empty scene="bag_empty" :title="translate('no_sales_in_this_period')" :text="translate('no_sales_in_this_period_help')" />
    @else
        <div class="k-table-wrap table-responsive">
            <table class="k-table k-table--folds">
                <thead><tr>
                    <th>{{ $kind === 'channel' ? translate('sales_channel') : translate('provider') }}</th>
                    <th class="k-table__num">{{ translate('sales') }}</th>
                    <th class="k-table__num">{{ translate('revenue') }}</th>
                    <th class="k-table__num">{{ translate('estimated_profit') }}</th>
                    <th class="k-table__num">{{ translate('actual_profit') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td class="k-cell--key">{{ $kind === 'channel' ? CostLabels::channel($line->key) : CostLabels::provider($line->key) }}</td>
                        <td class="k-table__num k-num">{{ $line->orders }}</td>
                        <td class="k-table__num k-num">{{ CostFormat::amount($line->revenue()) }}</td>
                        <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->estimatedProfit(), 'margin' => $line->estimatedMarginPercent(), 'completeness' => CostLabels::lineCompleteness($line, settled: false), 'complete' => $line->complete(settled: false), 'gaps' => $line->gaps()])</td>
                        <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->actualProfit(), 'margin' => $line->actualMarginPercent(), 'completeness' => CostLabels::lineCompleteness($line, settled: true), 'complete' => $line->complete(settled: true), 'gaps' => $line->gaps()])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
