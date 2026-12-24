{{-- Whose the credentials typed above are, when they take the place of stored ones. Neither answer is chosen beforehand: a payment is finished by the
     merchant that took it, and only the person who holds the new keys knows whether that merchant is still the one. --}}
<fieldset class="mt-3">
    <legend class="form-label fs-12">{{ translate('whose_are_the_credentials_typed_over_the_saved_ones') }}</legend>
    <div class="form-check">
        <input class="form-check-input" type="radio" name="merchant" value="same" id="{{ $formId }}-merchant-same">
        <label class="form-check-label" for="{{ $formId }}-merchant-same">
            {{ translate('the_same_merchants_so_they_replace_the_saved_ones') }}
        </label>
    </div>
    @unless ($replaced)
        <div class="form-check">
            <input class="form-check-input" type="radio" name="merchant" value="another" id="{{ $formId }}-merchant-another">
            <label class="form-check-label" for="{{ $formId }}-merchant-another">
                {{ translate('another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took') }}
            </label>
        </div>
    @endunless
</fieldset>
