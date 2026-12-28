<button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
<header class="k-dialog__head">
    <img class="k-plug__mark" data-k-if-there src="{{ getStorageImages(path: null, type: 'backend-basic',source: $path.'/public/addon.png') }}" alt="">
    <h2>{{ $addonName }}</h2>
    <p>{{ translate('four_answers_and_it_is_plugged_in') }}</p>
</header>
<form id="addon-list-activation-form" action="{{ route('admin.system-setup.addon-activation.activate-from-list') }}" method="post" autocomplete="off" novalidate="novalidate"
      class="form-advance-validation non-ajax-form-validate addon-list-activation-form">
    @csrf
    <input type="hidden" name="addon_name" value="{{ strtolower($fullData['module_name']) }}">
    <input type="hidden" name="software_type" value="addon">
    <input type="hidden" name="software_id" value="{{ base64_encode($fullData['software_id']) }}">
    <input type="hidden" name="path" value="{{ $path }}">
    <div class="modal-body">
        <div class="k-fields">
            <x-k.field class="form-group" :label="translate('Name')" for="addon_person_name" required><input type="text" id="addon_person_name" name="name" class="form-control" data-required-msg="{{ translate('name_is_field_is_required') }}" required></x-k.field>
            <x-k.field class="form-group" :label="translate('Email')" for="addon_person_email" required><input type="email" id="addon_person_email" name="email" class="form-control" dir="ltr" data-required-msg="{{ translate('email_is_field_is_required') }}" required></x-k.field>
            <x-k.field class="form-group" :label="translate('name_of_the_buyer_in_the_store')" for="addon_username" :hint="translate('exactly_as_it_is_there_without_spaces')" required><input type="text" id="addon_username" name="username" class="form-control" dir="ltr" data-required-msg="{{ translate('username_is_field_is_required') }}" required></x-k.field>
            <x-k.field class="form-group" :label="translate('purchase_code')" for="addon_purchase_key" required><input type="text" id="addon_purchase_key" name="purchase_key" class="form-control" dir="ltr" data-required-msg="{{ translate('purchase_key_field_is_required') }}" required></x-k.field>
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary addon-list-activation-submit {{ getDemoModeFormButton(type: 'class') }}">
            <span class="spinner-border spinner-border-sm d--none submit-spinner" role="status" aria-hidden="true"></span>
            <span class="submit-label">{{ translate('plug_in') }}</span>
        </button>
    </div>
</form>
