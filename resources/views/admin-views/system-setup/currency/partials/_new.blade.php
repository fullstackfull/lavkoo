<form action="{{ route('admin.system-setup.currency.store') }}" method="post" class="k-pane k-sheet" novalidate="novalidate">
    @csrf
    <x-k.part :title="translate('Add_New_Currency')" scene="ticket">
        <div class="k-fields k-part__fields">
            <x-k.field :label="translate('currency_name')" for="name" :hint="translate('as_the_shop_calls_it')" class="form-group" required>
                <input type="text" name="name" class="form-control" id="name" dir="auto" placeholder="{{ translate('United_States_Dollar') }}" value="{{ old('name') }}" data-required-msg="{{ translate('currency_name_is_required') }}" required>
            </x-k.field>
            <x-k.field :label="translate('sign_on_prices')" for="symbol" class="form-group" required>
                <input type="text" name="symbol" class="form-control" id="symbol" dir="auto" placeholder="$" value="{{ old('symbol') }}" data-required-msg="{{ translate('currency_symbol_is_required') }}" required>
            </x-k.field>
            <x-k.field :label="translate('code_of_three_letters')" for="currency_code" :hint="translate('banks_and_ways_to_pay_know_it_by_this')" class="form-group" required>
                <input type="text" name="code" class="form-control" id="currency_code" dir="ltr" placeholder="USD" value="{{ old('code') }}" data-required-msg="{{ translate('currency_code_is_required') }}" required>
            </x-k.field>
            @if($currencyModel['value']=='multi_currency')
                <x-k.field :label="translate('exchange_rate')" for="exchange_rate" :hint="translate('what_one_of_the_main_currency_is_worth_in_it')" class="form-group" required>
                    <input type="number" min="1" max="1000000" name="exchange_rate" step="any" class="form-control" id="exchange_rate" dir="ltr" value="{{ old('exchange_rate') }}" data-required-msg="{{ translate('exchange_rate_is_required') }}" placeholder="1.00" required>
                </x-k.field>
            @endif
        </div>
    </x-k.part>
    <x-k.save :making="true">
        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('add_the_currency') }}</button>
    </x-k.save>
</form>
