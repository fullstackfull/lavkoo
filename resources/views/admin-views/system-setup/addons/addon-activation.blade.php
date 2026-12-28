@extends('layouts.admin.app')

@section('title', translate('Addon_Activation_Process'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Addon_Activation_Process')" :subtitle="translate('an_app_that_was_bought_beside_the_shop_works_as_soon_as_its_purchase_is_written_here')" />

        @if(isset($addonData['deliveryman_app']))
            <form action="{{ route('admin.system-setup.addon-activation.activation') }}" method="post" novalidate="novalidate"
                  class="k-pane k-sheet k-bought form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                <input type="hidden" name="addon_name" value="deliveryman_app">
                <input type="hidden" name="software_type" value="addon">
                <input type="hidden" name="software_id" value="MzYwODUwNDE=">
                <x-k.part :title="translate('app_of_the_couriers')" :lead="translate('while_it_is_off_the_app_of_the_couriers_gets_no_answer_from_the_shop')">
                    <x-slot:beside><x-k.scene name="van" :height="86" /></x-slot:beside>
                    <x-k.line kind="switch" :label="translate('the_app_may_talk_to_the_shop')" for="deliveryman-app-status">
                        <label class="switcher" for="deliveryman-app-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="deliveryman-app-status"
                                   {{ isset($addonData['deliveryman_app']['activation_status']) && $addonData['deliveryman_app']['activation_status'] == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change-form" data-modal-form="#smtp-mail-config-form"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-off.png') }}"
                                   data-on-title="{{ translate('let_the_app_of_the_couriers_talk_to_the_shop') }}"
                                   data-off-title="{{ translate('cut_the_app_of_the_couriers_off') }}"
                                   data-on-message="<p>{{ translate('the_couriers_can_sign_in_as_soon_as_you_have_saved') }}</p>"
                                   data-off-message="<p>{{ translate('no_courier_can_work_with_the_app_as_soon_as_you_have_saved') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                    </x-k.line>
                </x-k.part>
                <x-k.part :title="translate('who_bought_it')">
                    <div class="k-fields k-part__fields">
                        <x-k.field class="form-group" :label="translate('Name')" for="person_name" required><input type="text" id="person_name" value="{{ showDemoModeInputValue(value: $addonData['deliveryman_app']['name'] ?? "") }}" name="name" class="form-control" data-required-msg="{{translate('name_is_field_is_required')}}" required></x-k.field>
                        <x-k.field class="form-group" :label="translate('Email')" for="person_email" required><input type="text" id="person_email" dir="ltr" value="{{ showDemoModeInputValue(value: $addonData['deliveryman_app']['email'] ?? "") }}" name="email" class="form-control" data-required-msg="{{translate('email_is_field_is_required')}}" required></x-k.field>
                        <x-k.field class="form-group" :label="translate('name_of_the_buyer_in_the_store')" for="username" :hint="translate('exactly_as_it_is_there_without_spaces')" required><input type="text" id="username" dir="ltr" value="{{ showDemoModeInputValue(value: $addonData['deliveryman_app']['username']) }}" name="username" class="form-control" data-required-msg="{{translate('username_is_field_is_required')}}" required></x-k.field>
                        <x-k.field class="form-group" :label="translate('purchase_code')" for="purchase_key" required><input type="text" id="purchase_key" dir="ltr" value="{{ showDemoModeInputValue(value: $addonData['deliveryman_app']['purchase_key']) }}" data-required-msg="{{translate('purchase_key_field_is_required')}}" name="purchase_key" class="form-control" required></x-k.field>
                    </div>
                </x-k.part>
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}" type="{{ getDemoModeFormButton(type: 'button') }}">{{ translate('save') }}</button>
                </x-k.save>
            </form>
        @else
            <x-k.empty class="k-pane k-plugs__none" scene="shelf" :title="translate('nothing_waits_to_be_activated')" />
        @endif
    </div>
@endsection
