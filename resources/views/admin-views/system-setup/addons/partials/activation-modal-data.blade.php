<button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
<header class="k-dialog__head">
    <img class="k-plug__mark" data-k-if-there src="{{ getStorageImages(path: null, type: 'backend-basic',source: $path.'/public/addon.png') }}" alt="">
    <h2>{{ $addonName }}</h2>
    <p>{{ translate('two_answers_from_your_purchase_and_it_is_plugged_in') }}</p>
</header>
<form action="{{ route('admin.system-setup.addon.activation') }}" method="post" autocomplete="off">
    @csrf
    <input type="text" name="path" value="{{ $path }}" hidden>
    <div class="modal-body">
        <x-k.field class="form-group" :label="translate('name_of_the_buyer_in_the_store')" for="username" required><input name="username" id="username" class="form-control" dir="ltr" required></x-k.field>
        <x-k.field class="form-group" :label="translate('purchase_code')" for="purchase_code" required><input name="purchase_code" id="purchase_code" class="form-control" dir="ltr" required></x-k.field>
    </div>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('plug_in') }}</button>
    </div>
</form>
