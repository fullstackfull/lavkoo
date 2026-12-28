{{-- What somebody who pays by hand is told and asked: where the money goes, how much, and what shows that it was sent. Drawn into #payment_method_field of whoever asks for it. --}}
@if ($method)
    <div class="lk-by-hand payment-list-area">
        <dl class="lk-by-hand__where">
            @foreach ($method['method_fields'] as $methodField)
                <div><dt>{{ ucfirst(translateIfKnown(str_replace('_', ' ', $methodField['input_name']))) }}</dt><dd><bdi>{{ $methodField['input_data'] }}</bdi><button type="button" class="lk-by-hand__copy click-to-copy-data-value" data-value="{{ $methodField['input_data'] }}" aria-label="{{ translate('copy') }}: {{ ucfirst(translateIfKnown(str_replace('_', ' ', $methodField['input_name']))) }}"><x-lk.icon name="copy" size="18" /></button></dd></div>
            @endforeach
            <div class="is-sum"><dt>{{ translate('amount') }}</dt><dd><x-lk.price :now="webCurrencyConverter(amount: $totalOfflineAmount)" /></dd></div>
        </dl>

        <input type="hidden" value="offline_payment" name="payment_method">
        <input type="hidden" value="{{ $method['id'] }}" name="method_id">
        <div class="lk-pairs">
            @foreach ($method['method_informations'] as $key => $information)
                <x-lk.field :label="ucfirst(translateIfKnown(str_replace('_', ' ', $information['customer_input'])))" :for="'by-hand-' . $method['id'] . '-' . $key" :needed="$information['is_required'] == 1">
                    <input type="text" id="by-hand-{{ $method['id'] }}-{{ $key }}" name="{{ $information['customer_input'] }}" placeholder="{{ ucfirst(translateIfKnown(str_replace('_', ' ', $information['customer_placeholder']))) }}" @required($information['is_required'] == 1)>
                </x-lk.field>
            @endforeach
        </div>
        <x-lk.field :label="translate('payment_note')" :for="'by-hand-' . $method['id'] . '-note'">
            <textarea id="by-hand-{{ $method['id'] }}-note" name="payment_note" rows="3" placeholder="{{ translate('insert_note') }}"></textarea>
        </x-lk.field>

        {{-- On the page one pays on, the button of the page sends this. --}}
        <div class="lk-by-hand__do">
            <button type="button" class="lk-btn form-cancel-button" data-dismiss="modal">{{ translate('close') }}</button>
            <button type="submit" class="lk-btn is-main form-loading-button">
                <span class="spinner-grow spinner-grow-sm" aria-hidden="true"></span>
                <span class="loading">{{ translate('Loading') }}...</span>
                <span class="default">{{ translate('submit') }}</span>
            </button>
        </div>
    </div>
@endif
