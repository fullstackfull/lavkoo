{{-- What is asked before a currency goes, and why one of them has to stay. --}}
<div class="modal fade k-dialog k-dialog--wide" id="defaultCurrencyChangeModal" tabindex="-1" aria-labelledby="defaultCurrencyChangeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <div class="modal-body"></div>
        </div>
    </div>
</div>

@foreach($currencies as $key =>$currency)
    @if ($default['value'] != $currency->id && $currencyModel['value'] !== 'multi_currency')
        <x-k.dialog :id="'currencyMainModal' . $currency->id" :title="translate('prices_are_kept_in') . ': ' . $currency->name . ' (' . $currency->code . ')'" :lead="translate('every_price_keeps_its_figure_and_is_read_in_this_currency_from_now_on')" scene="hourglass">
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('leave_it') }}</button>
                <button type="button" class="k-btn k-btn--danger mark-as-default-currency" data-bs-dismiss="modal" data-ajax="{{ route('admin.system-setup.currency.check-currency-update') }}" data-code="{{ $currency->code }}">{{ translate('keep_prices_in_it') }}</button>
            </div>
        </x-k.dialog>
    @endif
    <x-k.dialog :id="'currencyDeleteModal' . $currency->id" :title="translate('delete_the_currency') . ': ' . $currency->name" :lead="translate('it_goes_for_good_and_has_to_be_added_again')" scene="candle_out">
        <form action="{{ route('admin.system-setup.currency.delete') }}" method="post" class="modal-footer">
            @csrf
            <input type="hidden" name="id" value="{{ $currency->id }}">
            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('keep_it') }}</button>
            <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
        </form>
    </x-k.dialog>
    @if ($digitalPaymentStatus && $currency->must_required_for_gateway == 1)
        <x-k.dialog :id="'currency-modal' . $currency->id" :title="translate('this_currency_has_to_stay_on') . ': ' . $currency->name"
                    :lead="translate('a_way_to_pay_that_is_on_takes_no_other_currency_that_is_on') . ': ' . implode('، ', array_map(static fn (string $way): string => \App\Services\Payments\NameOfAGateway::shown(key: $way), $currency->supported_gateway)) . '.'" scene="lock">
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
                <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.payment-method.index') }}">{{ translate('open_the_ways_to_pay') }}</a>
            </div>
        </x-k.dialog>
    @endif
@endforeach
