{{--
    The market a settings row of a shop is written for (A1-10), asked only while there is more than one shop. A new row chooses it, from the markets whoever is signed in
    works with; a row that is there already shows its own and keeps it. $table names the table, $row the row that is edited, $chosen the market a page is
    about; $asksForMoney says the form takes amounts, which are typed in the money of the market, so the marks beside them follow the choice.
--}}
@use('App\Services\Storefront\MarketOfASettingsRow')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: $table))
    @php $nameOf = static fn (string $market): string => StorefrontChoice::nameOf(country: $market) . ' (' . StorefrontResolver::fromConfig()->currencyOf($market) . ')'; @endphp
    <div class="form-group mb-3">
        <label class="form-label" for="market-of-{{ $table }}">{{ translate('the_market_a_setting_is_for') }}</label>
        @isset($row)
            <input type="text" class="form-control" id="market-of-{{ $table }}" value="{{ $nameOf($markets->of(row: $row)) }}" disabled>
        @else
            <select class="form-select" name="{{ MarketOfASettingsRow::FIELD }}" id="market-of-{{ $table }}" data-the-money-follows="{{ (int) ($asksForMoney ?? false) }}">
                @foreach ($markets->choices(table: $table) as $market)
                    <option value="{{ $market }}" data-currency-symbol="{{ $markets->currencySymbolOf(market: $market) }}"
                        @selected(old(MarketOfASettingsRow::FIELD, $chosen ?? $markets->shownBy(request: request(), table: $table)) === $market)>{{ $nameOf($market) }}</option>
                @endforeach
            </select>
        @endisset
    </div>
    @if (!isset($row) && ($asksForMoney ?? false))
        @push('script')
            <script>
                'use strict';
                $('[data-the-money-follows="1"]').on('change', function () {
                    $('.settings-row-currency').text($(this).find('option:selected').data('currency-symbol'));
                });
            </script>
        @endpush
    @endif
@endif
