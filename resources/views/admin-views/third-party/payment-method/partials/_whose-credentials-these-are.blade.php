{{-- Whose the credentials typed above are, when they take the place of stored ones. Neither answer is chosen beforehand: a payment is finished by the
     merchant that took it, and only the person who holds the new keys knows whether that merchant is still the one. --}}
<fieldset class="k-whose">
    <legend>{{ translate('whose_are_the_credentials_typed_over_the_saved_ones') }}</legend>
    <label for="{{ $formId }}-merchant-same">
        <input type="radio" name="merchant" value="same" id="{{ $formId }}-merchant-same">
        {{ translate('the_same_merchants_so_they_replace_the_saved_ones') }}
    </label>
    @unless ($replaced)
        <label for="{{ $formId }}-merchant-another">
            <input type="radio" name="merchant" value="another" id="{{ $formId }}-merchant-another">
            {{ translate('another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took') }}
        </label>
    @endunless
</fieldset>
