{{-- Which piece, how many of it, why, a photograph, and what one gets back: in its window and on its page. --}}
@use('App\Services\Refund\ExchangeOfAReturn')
@php
    $says = app(\App\Services\Refund\WhatAReturnMaySay::class)->of($order_details);
    $left = $says['pieces_left'];
    $asksHowMany = $says['by_the_piece'] && $left > 0 && $order_details->qty > 1;
    $isAPart = $asksHowMany && $left < $order_details->qty;
@endphp
<div class="lk-giveback__say">
    @unless ($isAGuest ?? false)@include('web-views.users-profile.orders._piece', ['detail' => $order_details])@endunless
    @if ($asksHowMany)
        <x-lk.field :label="translate('how_many_do_you_send_back')" for="refund-pieces-{{ $id }}" :hint="$isAPart ? translate('you_asked_for_the_others_already') : null">
            <x-lk.select>
                <select id="refund-pieces-{{ $id }}" name="quantity" data-lk-pieces data-of="{{ $order_details->qty }}">
                    @foreach ($says['worth'] as $worth)
                        <option value="{{ $loop->iteration }}" data-worth="{{ webCurrencyConverter(amount: $worth) }}" @selected($loop->last)>{{ $loop->iteration }}</option>
                    @endforeach
                </select>
            </x-lk.select>
        </x-lk.field>
    @endif
    @if ($says['reasons'])
        <x-lk.field :label="translate('why_do_you_give_it_back')" for="refund-code-{{ $id }}" needed>
            <x-lk.select>
                <select id="refund-code-{{ $id }}" name="reason_code" data-required-msg="{{ translate('refund_reason_is_required') }}" required>
                    <option value="">{{ translate('choose_a_reason') }}</option>
                    @foreach ($says['reasons'] as $reason)<option value="{{ $reason['code'] }}">{{ $reason['label'] }}</option>@endforeach
                </select>
            </x-lk.select>
        </x-lk.field>
        <x-lk.field :label="translate('tell_the_shop_more_about_it')" for="refund-reason-{{ $id }}" free>
            <textarea rows="3" id="refund-reason-{{ $id }}" name="refund_reason" placeholder="{{ translate('write_here') }}"></textarea>
        </x-lk.field>
    @else
        <x-lk.field :label="translate('why_do_you_give_it_back')" for="refund-reason-{{ $id }}" needed>
            <textarea rows="4" id="refund-reason-{{ $id }}" name="refund_reason" data-required-msg="{{ translate('refund_reason_is_required') }}" required placeholder="{{translate('write_here')}}"></textarea>
        </x-lk.field>
    @endif
    @if ($says['exchange'])
        <fieldset class="lk-giveback__wanted">
            <legend>{{ translate('what_would_you_like_for_it') }}</legend>
            <x-lk.choice :title="translate('my_money_back')">
                <x-slot:input><input type="radio" name="wanted" value="{{ ExchangeOfAReturn::THE_MONEY }}" checked></x-slot:input>
            </x-lk.choice>
            <x-lk.choice :title="translate('another_one_instead')" :text="translate('it_is_sent_to_the_address_of_the_order_and_costs_nothing')">
                <x-slot:input><input type="radio" name="wanted" value="{{ ExchangeOfAReturn::ANOTHER_ONE }}"></x-slot:input>
            </x-lk.choice>
            <x-lk.field :label="translate('which_one_would_you_like')" for="refund-other-{{ $id }}">
                <x-lk.select>
                    <select id="refund-other-{{ $id }}" name="wanted_variant">
                        @foreach ($says['exchange'] as $choice)<option value="{{ $choice['variant'] }}" @selected($choice['variant'] === $order_details->variant)>{{ $choice['label'] }}</option>@endforeach
                    </select>
                </x-lk.select>
            </x-lk.field>
        </fieldset>
    @endif
    <div class="lk-photos">
        <b>{{ translate('show_it_with_a_picture') }}</b>
        @if ($isAGuest ?? false)
            <input type="file" data-picture="refund_photo" name="images[]" multiple accept="{{ getFileUploadFormats(skip: '.svg') }}" aria-label="{{ translate('upload_images') }}">
        @else
        <div class="upload_images_area">
            <div class="filearray"></div>
            <div class="selected-files-container"></div>
            <label class="lk-photos__more">
                <x-lk.icon name="camera" size="24" /><span class="lk-unseen">{{ translate('upload_images') }}</span>
                <input type="file" data-picture="refund_photo" class="msgfilesValue" data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('only_image_file_is_allowed') }}" multiple accept="{{ getFileUploadFormats(skip: '.svg') }}">
            </label>
        </div>
        @endif
        <x-media-guide for="refund_photo" />
    </div>
</div>
@include('web-views.users-profile.orders._back', ['givesBack' => $isAPart ? end($says['worth']) : null])
