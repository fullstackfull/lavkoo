<form action="{{ route('admin.system-setup.currency.system-currency-update') }}" method="post">
    @csrf
    <header class="k-dialog__head">
        <x-k.scene name="hourglass" :height="76" />
        <h2 id="defaultCurrencyChangeModalLabel">{{ translate('prices_are_kept_in') }}: {{ $defaultCurrency?->name }} <bdi>({{ $defaultCurrency?->code }})</bdi></h2>
        <p>{{ translate('every_rate_is_reckoned_anew_look_them_over') }}</p>
    </header>
    <input type="hidden" name="default_currency_id" value="{{ $defaultCurrency?->id }}">
    <ul class="k-new-rates" dir="ltr">
        @foreach($currencyExchangeRate as $key => $currencyItem)
            <li>
                <label for="new-rate-{{ $currencyItem?->code }}">1 {{ $defaultCurrency?->code }} =</label>
                <input type="number" min="0" max="100000000" name="exchange_rate[{{ $currencyItem?->code }}]" class="form-control" id="new-rate-{{ $currencyItem?->code }}" step="any"
                       value="{{ $currencyItem?->exchange_rate }}" required {{ $currencyItem?->code == $defaultCurrency?->code ? 'readonly' : '' }}>
                <span><b>{{ $currencyItem?->code }}</b> <small dir="auto">{{ $currencyItem?->name }}</small></span>
            </li>
        @endforeach
    </ul>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('leave_it') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('keep_prices_in_it') }}</button>
    </div>
</form>
