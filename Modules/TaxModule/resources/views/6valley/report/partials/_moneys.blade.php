{{--
    What a tax report comes to, a line for each money its orders were sold in: the market, and its figures beside it.
    $columns: a list of label, figures (as TaxReportMoney answers them) and whether it is the tax. $orders: how many orders are behind them, or null.
--}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use App\Services\Storefront\StorefrontChoice;

    $codes = array_filter(array_column($columns[0]['figures'], 'currency_code'));
    $areMarketsTold = array_filter(array_map(WordsOfTheVisits::marketOf(...), $codes)) !== [];
    // One money of a shop of one country needs no column that says which it is.
    $isEachNamed = $areMarketsTold || count($codes) > 1;
@endphp
<dl @class(['k-pane k-moneys', 'k-moneys--long' => count($columns) > 2])>
    @if ($orders !== null)
        <div class="is-count">
            <dt>{{ translate('Total_Orders') }}</dt>
            <dd class="k-num">{{ number_format($orders) }}</dd>
            @if (count($codes) > 4)<x-k.scene name="receipt" :height="150" />@endif
        </div>
    @endif
    @if ($isEachNamed)
        <div class="is-market">
            <dt>{{ $areMarketsTold ? translate('market') : translate('currency') }}</dt>
            <dd>
                @foreach ($columns[0]['figures'] as $figure)
                    @php($market = WordsOfTheVisits::marketOf($figure['currency_code']))
                    <span>@if ($market)<x-k.flag :market="$market" :size="20" /><b>{{ StorefrontChoice::nameOf(country: $market) }}</b>@else{{ $figure['currency_code'] ?? '–' }}@endif</span>
                @endforeach
            </dd>
        </div>
    @endif
    @foreach ($columns as $column)
        {{-- On the phone the figures wrap onto a second row, and its lines carry the flags again. --}}
        @if ($loop->index === 1 && $isEachNamed && count($columns) > 2)
            <div class="is-market is-again" aria-hidden="true"><dt>&nbsp;</dt><dd>
                @foreach ($columns[0]['figures'] as $figure)
                    @php($market = WordsOfTheVisits::marketOf($figure['currency_code']))
                    <span>@if ($market)<x-k.flag :market="$market" :size="20" />@else{{ $figure['currency_code'] ?? '–' }}@endif</span>
                @endforeach
            </dd></div>
        @endif
        <div @class(['is-tax' => $column['isTax'] ?? false])>
            <dt>{{ $column['label'] }}</dt>
            <dd class="k-num">{{ $reportMoney->printed(figures: $column['figures']) }}</dd>
        </div>
    @endforeach
</dl>
