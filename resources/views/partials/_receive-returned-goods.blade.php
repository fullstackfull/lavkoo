{{-- What whoever stands before goods that came back says of them. Expects $action and the $number of the return. --}}
<form action="{{ $action }}" method="post" class="k-receive">
    @csrf
    <x-k.field :label="translate('are_the_goods_here_and_fit_for_sale')" :for="'fit-' . $number" required>
        <select name="is_fit_for_sale" id="fit-{{ $number }}" class="form-control" required>
            <option value="" selected disabled>{{ translate('choose_an_answer') }}</option>
            <option value="1">{{ translate('whole_and_unopened_put_them_on_the_shelf') }}</option>
            <option value="0">{{ translate('opened_damaged_or_expired_keep_them_off_the_shelf') }}</option>
        </select>
    </x-k.field>
    <x-k.field :label="translate('what_did_you_see')" :for="'seen-' . $number">
        <input type="text" name="note" id="seen-{{ $number }}" class="form-control" maxlength="500" dir="auto">
    </x-k.field>
    <button class="k-btn k-btn--primary">{{ translate('save_that_it_arrived') }}</button>
</form>
