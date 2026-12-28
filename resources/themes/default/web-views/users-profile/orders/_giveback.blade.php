{{-- Which piece, why, a photograph, and what one gets back: in its window and on its page. --}}
<div class="lk-giveback__say">
    @include('web-views.users-profile.orders._piece', ['detail' => $order_details])
    <x-lk.field :label="translate('why_do_you_give_it_back')" for="refund-reason-{{ $id }}" needed>
        <textarea rows="4" id="refund-reason-{{ $id }}" name="refund_reason" data-required-msg="{{ translate('refund_reason_is_required') }}" required placeholder="{{translate('write_here')}}"></textarea>
    </x-lk.field>
    <div class="lk-photos">
        <b>{{ translate('show_it_with_a_picture') }}</b>
        <div class="upload_images_area">
            <div class="filearray"></div>
            <div class="selected-files-container"></div>
            <label class="lk-photos__more">
                <x-lk.icon name="camera" size="24" /><span class="lk-unseen">{{ translate('upload_images') }}</span>
                <input type="file" data-picture="refund_photo" class="msgfilesValue" data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('only_image_file_is_allowed') }}" multiple accept="{{ getFileUploadFormats(skip: '.svg') }}">
            </label>
        </div>
        <x-media-guide for="refund_photo" />
    </div>
</div>
@include('web-views.users-profile.orders._back')
