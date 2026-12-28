@php
    use App\Services\Marketplace\SellerMarketScope;
    use App\Services\Storefront\ProductCountry;
    use Illuminate\Support\Arr;

    $newRowMarkets = app(SellerMarketScope::class)->marketsToChooseInThePanel();
    $newRowMarket = $newRowMarkets === [] ? null : old(SellerMarketScope::REQUEST_FIELD, app(SellerMarketScope::class)->marketOfANewRow());
@endphp
@if ($newRowMarkets !== [])
    <x-k.field class="k-market-of-it" :label="translate('market')" for="market-of-a-new-row" required :hint="translate('name_the_market_this_belongs_to_your_account_works_in_more_than_one')">
        <select class="form-control action-select-onchange-get-view" id="market-of-a-new-row" name="{{ SellerMarketScope::REQUEST_FIELD }}" required data-k-keeps-typed
                data-required-msg="{{ translate('name_the_market_this_belongs_to_your_account_works_in_more_than_one') }}"
                data-url-prefix="{{ url()->current() . '?' . Arr::query([...Arr::except(request()->query(), SellerMarketScope::REQUEST_FIELD), SellerMarketScope::REQUEST_FIELD => '']) }}">
            <option value="" disabled @selected($newRowMarket === null)>{{ translate('choose_the_market') }}</option>
            @foreach ($newRowMarkets as $market)
                <option value="{{ $market }}" @selected($market === $newRowMarket)>{{ ProductCountry::label(country: $market) }}</option>
            @endforeach
        </select>
    </x-k.field>
@endif
