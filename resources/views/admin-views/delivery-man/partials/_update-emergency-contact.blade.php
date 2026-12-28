{{-- The window in which one number of the address book is changed. Expects `emergencyContact`. --}}
<div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="k-contact-title">{{translate('change_this_number')}}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="modal-body">
            <form action="{{route('admin.delivery-man.emergency-contact.update',['id'=>$emergencyContact['id']])}}" method="post" class="k-numbers__edit">
                @csrf
                <x-k.field :label="translate('contact_name')" for="contact-name-now" required>
                    <input type="text" name="name" id="contact-name-now" class="k-input" dir="auto" value="{{$emergencyContact['name']}}" required>
                </x-k.field>
                <x-k.field :label="translate('phone')" for="contact-phone-now" required>
                    <input value="{{ str_starts_with($emergencyContact['phone'], '+') ? $emergencyContact['phone'] : \App\Models\DeliveryMan::countryCodeWithItsPlus($emergencyContact['country_code']) . $emergencyContact['phone'] }}" type="tel" name="phone" id="contact-phone-now" class="k-input" required>
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
            </form>
        </div>
    </div>
</div>
