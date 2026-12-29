{{-- The cash a rider hands over: which money, how much, and what stays with them (areas/team.js counts it while it is typed). Expects `deliveryMan` and `riderAccount`. --}}
<form action="{{ route('admin.delivery-man.cash-receive', ['id' => $deliveryMan['id']]) }}" method="post" class="k-cash-in" data-k-take
      data-k-left="{{ translate('stays_with_them') }}" data-k-nothing="{{ translate('nothing_stays_with_them') }}" data-k-more="{{ translate('this_is_more_than_they_have_on_them') }}">
    @csrf
    @if (isset($riderAccount) && $riderAccount->count() > 1)
        <fieldset class="k-cash-in__moneys">
            <legend>{{ translate('which_money_is_handed_over') }}</legend>
            @foreach ($riderAccount as $held)
                <label>
                    <input type="radio" name="currency_code" value="{{ $held['currency_code'] }}" required
                           data-held="{{ riderMoney(currencyCode: $held['is_platform_money'] ? null : $held['currency_code'], amount: $held['cash_in_hand']) }}">
                    <span class="k-num">{{ riderMoney(currencyCode: $held['is_platform_money'] ? null : $held['currency_code'], amount: $held['cash_in_hand']) }}</span>
                </label>
            @endforeach
        </fieldset>
    @elseif (isset($riderAccount))
        <input type="hidden" name="currency_code" value="{{ $riderAccount->first()['currency_code'] ?? '' }}">
    @endif
    @php $all = riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan['wallet'] ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode(type: 'default')) : 0); @endphp
    @if (!isset($riderAccount) || $riderAccount->count() < 2)
        <p class="k-cash-in__has">{{ translate('they_have_on_them_now') }}: <strong class="k-num" data-k-held>{{ $all }}</strong></p>
    @endif
    <x-k.field :label="translate('the_sum_you_counted')" for="cash-taken" required>
        <div class="k-cash-in__sum">
            <input type="number" name="amount" id="cash-taken" class="k-input" step="any" min="0" inputmode="decimal" required autocomplete="off">
            <button type="button" class="k-quick" data-k-all hidden>{{ translate('all_they_have') }}</button>
        </div>
    </x-k.field>
    <p class="k-cash-in__left" role="status" data-k-said></p>
    <button type="submit" class="k-btn k-btn--primary">{{ translate('i_have_the_cash') }}</button>
</form>
