@foreach($currencies as $key =>$currency)
    @php $drawer = 'offcanvas-currency-' . str_replace(' ', '-', $currency->code); @endphp
    <form action="{{ route('admin.system-setup.currency.update') }}" method="post">
        @csrf
        <div class="offcanvas offcanvas-end" tabindex="-1" id="{{ $drawer }}" aria-labelledby="{{ $drawer }}-Label">
            <div class="offcanvas-header">
                <h3 id="{{ $drawer }}-Label">{{ translate('Edit_Currency') }}: <bdi>{{ $currency->code }}</bdi></h3>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="offcanvas-body k-one-under-other">
                <input type="hidden" name="id" value="{{ $currency->id }}">
                <x-k.field :label="translate('currency_name')" :for="'name-' . $currency['code']" :hint="translate('as_the_shop_calls_it')" required>
                    <input type="text" name="name" class="form-control" id="name-{{ $currency['code'] }}" dir="auto" value="{{ $currency['name'] }}" required>
                </x-k.field>
                <x-k.field :label="translate('sign_on_prices')" :for="'symbol-' . $currency['code']" required>
                    <input type="text" name="symbol" class="form-control" id="symbol-{{ $currency['code'] }}" dir="auto" value="{{ $currency['symbol'] }}" placeholder="$" required>
                </x-k.field>
                <x-k.field :label="translate('code_of_three_letters')" :for="'currency_code-' . $currency['code']" :hint="translate('banks_and_ways_to_pay_know_it_by_this')" required>
                    <input type="text" name="code" class="form-control" id="currency_code-{{ $currency['code'] }}" dir="ltr" value="{{ $currency['code'] }}" placeholder="USD" required>
                </x-k.field>
                @if($currencyModel['value']=='multi_currency')
                    <x-k.field :label="translate('exchange_rate')" :for="'exchange_rate-' . $currency['code']" :hint="translate('what_one_of_the_main_currency_is_worth_in_it')" required>
                        <input type="number" min="0" max="1000000" name="exchange_rate" step="any" class="form-control" id="exchange_rate-{{ $currency['code'] }}" dir="ltr" value="{{ $currency['exchange_rate'] }}">
                    </x-k.field>
                @else
                    <input type="hidden" name="exchange_rate" value="1">
                @endif
            </div>
            <div class="offcanvas-footer k-two-ways">
                <button type="reset" class="k-btn k-btn--secondary">{{ translate('reset') }}</button>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
            </div>
        </div>
    </form>
@endforeach
