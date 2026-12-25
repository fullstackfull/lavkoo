@use('App\Services\Markets\MarketRules')
<div class="row g-3">
    <div class="col-md-6">
        <x-k.field :label="translate('currency')" name="currency" :hint="translate('the_three_letters_of_the_currency_code')">
            <input class="form-control" id="currency" name="currency" maxlength="3" dir="ltr" placeholder="EGP" value="{{ old('currency', $market['currency'] ?? '') }}">
        </x-k.field>
    </div>
    <div class="col-md-6">
        <x-k.field :label="translate('digits_after_the_point')" name="decimals" :hint="translate('three_for_a_currency_of_a_thousand_parts_such_as_the_dinar')">
            <select class="form-select" id="decimals" name="decimals">
                @foreach (MarketRules::DECIMALS as $count)
                    <option value="{{ $count }}" @selected((int) old('decimals', $market['decimals'] ?? MarketRules::DECIMALS_OF_MOST_CURRENCIES) === $count)>{{ $count }}</option>
                @endforeach
            </select>
        </x-k.field>
    </div>
</div>
