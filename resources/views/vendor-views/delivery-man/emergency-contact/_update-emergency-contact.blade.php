{{-- The window in which one number is changed. Expects `emergencyContact`. --}}
<div class="modal-dialog modal-dialog-centered k-dialog--narrow" role="document">
    <div class="modal-content">
        <button type="button" class="k-dialog__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        <header class="k-dialog__head"><h2 id="k-contact-title">{{translate('change_this_number')}}</h2></header>
        <div class="modal-body">
            <form action="{{route('vendor.delivery-man.emergency-contact.update',['id'=>$emergencyContact['id']])}}" method="post" class="k-numbers__edit">
                @csrf
                <x-k.field :label="translate('contact_name')" for="contact-name-now" required>
                    <input type="text" name="name" id="contact-name-now" class="form-control" dir="auto" value="{{$emergencyContact['name']}}" required>
                </x-k.field>
                <x-k.field :label="translate('phone')" for="contact-phone-now" required>
                    <input type="tel" name="phone" id="contact-phone-now" class="form-control" value="{{ $emergencyContact['phone'] }}" required>
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
            </form>
        </div>
    </div>
</div>
