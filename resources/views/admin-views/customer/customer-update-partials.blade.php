@php
    $keptPicture = getStorageImages(path: $customer->image_full_url, type: 'backend-profile');
@endphp
<div class="offcanvas offcanvas-end" tabindex="-1" id="profileUpdateOffcanvas" aria-labelledby="profileUpdateOffcanvasLabel">
    <form action="{{ route('admin.customer.profile-update') }}" method="POST" enctype="multipart/form-data" class="k-own-filter form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
        @csrf
        <input type="hidden" name="id" value="{{ $customer['id'] }}">
        <div class="offcanvas-header">
            <h3 id="profileUpdateOffcanvasLabel">{{ translate('edit_the_details') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part k-sitting">
                <x-k.drop round :src="$keptPicture">
                    <input type="file" data-picture="person" name="image" class="upload-file__input single_file_input" accept=".webp, .jpg, .jpeg, .png, .gif" value="" aria-label="{{ translate('Customer_Profile') }}">
                </x-k.drop>
                <x-media-guide for="person" />
            </div>
            <div class="k-own-filter__part">
                <x-k.field :label="translate('first_Name')" for="k-f-name" required>
                    <input type="text" class="k-input" id="k-f-name" value="{{ $customer['f_name'] }}" placeholder="{{ translate('first_Name') }}" name="f_name" dir="auto" required>
                </x-k.field>
                <x-k.field :label="translate('last_Name')" for="k-l-name" required>
                    <input type="text" class="k-input" id="k-l-name" value="{{ $customer['l_name'] }}" placeholder="{{ translate('last_Name') }}" name="l_name" dir="auto" required>
                </x-k.field>
                <x-k.field :label="translate('Customer_Email')" for="k-email" required>
                    <input type="email" class="k-input" id="k-email" value="{{ $customer['email'] }}" placeholder="{{ translate('Type_Customer_Email') }}" name="email" dir="ltr" required>
                </x-k.field>
            </div>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" type="reset">{{ translate('Reset') }}</x-k.button>
            <x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>
        </div>
    </form>
</div>
