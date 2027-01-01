{{-- The records of an order that say its money went back another way, for a refund that would come to more than was paid beside them. Drawn only after the
     refund was not sent because of them. Expects $paymentId, $currency and $id, which is this form's own. --}}
@php
    use App\Services\Refund\MaySendBack;
    use App\Services\Refund\NotHandedOver;

    $givenAnotherWay = session(MaySendBack::SHOWN);
@endphp
@if (($givenAnotherWay['payment'] ?? null) === (string) $paymentId)
    <fieldset class="k-field">
        <legend class="k-field__label">{{ translate('tick_the_money_that_nobody_handed_over') }}</legend>
        @foreach ($givenAnotherWay['records'] as $record)
            <div class="k-choice">
                <input class="form-check-input" type="checkbox" id="{{ $id }}-{{ $record['name'] }}" name="{{ NotHandedOver::RECORDS_FIELD }}[]" value="{{ $record['name'] }}" @checked(in_array($record['name'], (array) old(NotHandedOver::RECORDS_FIELD), true))>
                <label for="{{ $id }}-{{ $record['name'] }}">
                    <span class="k-num" dir="ltr">{{ amountWithCode(amount: $record['amount'], currencyCode: $currency) }}</span>
                    {{ match ($record['way']) {
                        'cash', 'in_cash' => translate('the_money_went_back_in_cash'),
                        'by_bank_transfer' => translate('the_money_went_back_by_bank_transfer'),
                        default => translate('written_down_as_given_by_hand'),
                    } }}
                </label>
                <p>{{ translate('order') }} <span class="k-num">{{ $record['order'] }}</span></p>
            </div>
        @endforeach
        <x-k.field :label="translate('how_you_know_that_nobody_handed_it_over')" :for="$id . '-why-not'" :hint="translate('your_name_and_these_words_are_kept_and_the_record_is_marked_as_not_given')">
            <textarea class="form-control" id="{{ $id }}-why-not" name="{{ NotHandedOver::REASON_FIELD }}" rows="2" dir="auto" maxlength="{{ NotHandedOver::LONGEST_REASON }}">{{ old(NotHandedOver::REASON_FIELD) }}</textarea>
        </x-k.field>
    </fieldset>
@endif
