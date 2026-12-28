<div class="k-askings">
    <x-k.field :label="translate('currency')" name="currency" :hint="translate('the_three_letters_of_the_currency_code')">
        <input class="form-control" id="currency" name="currency" maxlength="3" dir="ltr" placeholder="EGP" value="{{ old('currency', $market['currency'] ?? '') }}">
    </x-k.field>
    <x-k.field :label="translate('digits_after_the_point')" :hint="translate('the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved')">
        <p @class(['k-readout', 'k-num' => isset($market['decimals']), 'is-unknown' => !isset($market['decimals'])]) data-decimals>{{ $market['decimals'] ?? translate('not_known_yet') }}</p>
    </x-k.field>
</div>
