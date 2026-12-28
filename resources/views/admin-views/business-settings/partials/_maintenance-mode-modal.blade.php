{{-- Closing the shop: the door that closes, for whom, for how long and what they will read. What is written is on the sign before it is saved. --}}
@php
    $businessMode = getWebConfig(name: 'business_mode');
    $totalSystemInMaintenance = 0;
    if (array_key_exists('user_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['user_app']) {
        $totalSystemInMaintenance++;
    }
    if (array_key_exists('user_website', $maintenanceSystemSetup) && $maintenanceSystemSetup['user_website']) {
        $totalSystemInMaintenance++;
    }
    if ($businessMode == 'multi' && array_key_exists('vendor_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['vendor_app']) {
        $totalSystemInMaintenance++;
    }
    if ($businessMode == 'multi' && array_key_exists('vendor_panel', $maintenanceSystemSetup) && $maintenanceSystemSetup['vendor_panel']) {
        $totalSystemInMaintenance++;
    }
    if (array_key_exists('deliveryman_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['deliveryman_app']) {
        $totalSystemInMaintenance++;
    }
    $sorry = translate('sorry_for_the_inconvenience!') . ' ' . translate('we_are_currently_undergoing_scheduled_maintenance_to_improve_our_services.') . ' ' . translate('we_will_be_back_shortly.') . ' ' . translate('thank_you_for_your_patience.');
@endphp
<div class="modal fade k-dialog k-closing" id="maintenance-mode-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="maintenance-mode-name" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="{{ route('admin.business-settings.maintenance-mode') }}" class="modal-content" id="maintenance-mode-form" data-k-bench data-k-closing>
            @csrf
            <button type="button" class="k-dialog__close maintenance-cancel-button" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <div class="modal-body">
                <div class="k-closing__front" data-k-follows="maintenance_mode" aria-hidden="true">
                    <div class="k-closing__door">
                        <x-k.scene name="door" :height="250" />
                        <span class="k-closing__shutter"></span>
                    </div>
                    <div class="k-closing__sign">
                        <b data-k-mirror="maintenance_message" data-k-empty="{{ translate('we_are_working_on_something_special!') }}"></b>
                        <p data-k-mirror="message_body" data-k-empty="{{ $sorry }}"></p>
                        <span data-k-when="business_number"><x-k.icon name="phone" :size="14" /><bdi dir="ltr">{{ getWebConfig(name: 'company_phone') }}</bdi></span>
                        <span data-k-when="business_email"><x-k.icon name="mail" :size="14" /><bdi dir="ltr">{{ getWebConfig(name: 'company_email') }}</bdi></span>
                    </div>
                </div>

                <div class="k-closing__asks">
                    <header class="k-closing__head">
                        <h2 id="maintenance-mode-name">{{ translate('close_the_shop_for_a_while') }}</h2>
                        <p>{{ translate('whoever_you_choose_cannot_come_in_until_it_opens_again') }}</p>
                    </header>
                    <label class="k-closing__switch" for="maintenance-mode-checkbox">
                        <span data-k-when="maintenance_mode">{{ translate('the_door_is_closed') }}</span>
                        <span data-k-when="!maintenance_mode">{{ translate('the_door_is_open') }}</span>
                        <span class="switcher">
                            <input type="checkbox" class="switcher_input" name="maintenance_mode" id="maintenance-mode-checkbox" value="1" {{ $businessSetting['maintenance_mode'] ? 'checked' : '' }}>
                            <span class="switcher_control"></span>
                        </span>
                    </label>

                    <fieldset>
                        <legend>{{ translate('closed_for') }}</legend>
                        <div class="k-chips">
                            <label class="k-chipchoice" for="allSystemSelection"><input class="visually-hidden system-checkbox" name="all_system" type="checkbox" {{ $businessMode == 'multi' && $totalSystemInMaintenance == 5 ? 'checked' : '' }} {{ $businessMode == 'single' && $totalSystemInMaintenance == 3 ? 'checked' : '' }} id="allSystemSelection"><span>{{ translate('everyone') }}</span></label>
                            <label class="k-chipchoice" for="userWebsiteCheckbox"><input class="visually-hidden system-checkbox" name="user_website" type="checkbox" value="1" {{ array_key_exists('user_website', $maintenanceSystemSetup) && $maintenanceSystemSetup['user_website'] == 1 ? 'checked' :'' }} id="userWebsiteCheckbox"><span>{{ translate('user_website') }}</span></label>
                            <label class="k-chipchoice" for="userAppCheckbox"><input class="visually-hidden system-checkbox" name="user_app" type="checkbox" value="1" {{ array_key_exists('user_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['user_app'] == 1 ? 'checked' :'' }} id="userAppCheckbox"><span>{{ translate('user_app') }}</span></label>
                            <label class="k-chipchoice" for="vendorPanelCheckbox" @if ($businessMode == 'single') hidden @endif><input class="visually-hidden system-checkbox" name="vendor_panel" type="checkbox" value="1" {{ array_key_exists('vendor_panel', $maintenanceSystemSetup) && $maintenanceSystemSetup['vendor_panel'] == 1 ? 'checked' :'' }} id="vendorPanelCheckbox"><span>{{ translate('vendor_panel') }}</span></label>
                            <label class="k-chipchoice" for="vendorAppCheckbox" @if ($businessMode == 'single') hidden @endif><input class="visually-hidden system-checkbox" name="vendor_app" type="checkbox" value="1" {{ array_key_exists('vendor_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['vendor_app'] == 1 ? 'checked' :'' }} id="vendorAppCheckbox"><span>{{ translate('vendor_app') }}</span></label>
                            <label class="k-chipchoice" for="deliverymanAppCheckbox"><input class="visually-hidden system-checkbox" name="deliveryman_app" type="checkbox" value="1" {{ array_key_exists('deliveryman_app', $maintenanceSystemSetup) && $maintenanceSystemSetup['deliveryman_app'] == 1 ? 'checked' :'' }} id="deliverymanAppCheckbox"><span>{{ translate('deliveryman_app') }}</span></label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>{{ translate('for_how_long') }}</legend>
                        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('for_how_long') }}">
                            <label for="one_day"><input class="visually-hidden" type="radio" name="maintenance_duration" {{ isset($selectedMaintenanceDuration['maintenance_duration']) && $selectedMaintenanceDuration['maintenance_duration'] == 'one_day' ? 'checked' : '' }} value="one_day" id="one_day">{{ translate('For_24_Hours') }}</label>
                            <label for="one_week"><input class="visually-hidden" type="radio" name="maintenance_duration" {{ isset($selectedMaintenanceDuration['maintenance_duration']) && $selectedMaintenanceDuration['maintenance_duration'] == 'one_week' ? 'checked' : '' }} value="one_week" id="one_week">{{ translate('For_1_Week') }}</label>
                            <label for="until_change"><input class="visually-hidden" type="radio" name="maintenance_duration" {{ isset($selectedMaintenanceDuration['maintenance_duration']) && $selectedMaintenanceDuration['maintenance_duration'] == 'until_change' ? 'checked' : '' }} value="until_change" id="until_change">{{ translate('Until_I_change') }}</label>
                            <label for="customize"><input class="visually-hidden" type="radio" name="maintenance_duration" {{ isset($selectedMaintenanceDuration['maintenance_duration']) && $selectedMaintenanceDuration['maintenance_duration'] == 'customize' ? 'checked' : '' }} value="customize" id="customize">{{ translate('Customize') }}</label>
                        </div>
                        <div class="start-and-end-date k-closing__days" data-k-when="!maintenance_duration=until_change">
                            <label class="k-moment"><span>{{ translate('from') }}</span> <b data-k-moment="startDate">{{ translate('choose_a_day') }}</b>
                                <input type="datetime-local" name="start_date" id="startDate" aria-label="{{ translate('Start_Date') }}" value="{{ old('start_date', $selectedMaintenanceDuration['start_date'] ?? '') }}" required></label>
                            <label class="k-moment"><span>{{ translate('until') }}</span> <b data-k-moment="endDate">{{ translate('choose_a_day') }}</b>
                                <input type="datetime-local" name="end_date" id="endDate" aria-label="{{ translate('End_Date') }}" value="{{ old('end_date', $selectedMaintenanceDuration['end_date'] ?? '') }}" required></label>
                        </div>
                        <small id="dateError" class="k-closing__wrong" role="alert">{{ translate('start_date_cannot_be_greater_than_end_date.') }}</small>
                    </fieldset>

                    <div id="advanceFeatureButtonDiv">
                        <button type="button" id="advanceFeatureToggle" class="k-btn k-btn--secondary maintenance-advance-feature-button">{{ translate('change_what_is_written_on_the_sign') }}</button>
                    </div>
                    <div class="k-closing__words" id="advanceFeatureSection">
                        <x-k.field :label="translate('Maintenance_Message')" for="maintenance-message">
                            <input type="text" class="form-control" name="maintenance_message" id="maintenance-message" placeholder="{{ translate('we_are_working_on_something_special!') }}" maxlength="100" value="{{ $selectedMaintenanceMessage['maintenance_message'] ?? '' }}">
                        </x-k.field>
                        <x-k.field :label="translate('Message_Body')" for="maintenance-message-body">
                            <textarea class="form-control" name="message_body" id="maintenance-message-body" maxlength="255" rows="3" placeholder="{{ $sorry }}">{{ isset($selectedMaintenanceMessage['message_body']) && $selectedMaintenanceMessage['message_body'] ? $selectedMaintenanceMessage['message_body'] : '' }}</textarea>
                        </x-k.field>
                        <fieldset>
                            <legend>{{ translate('Show_Contact_Info') }}</legend>
                            <div class="k-chips">
                                <label class="k-chipchoice" for="businessNumber"><input class="visually-hidden" type="checkbox" name="business_number" value="1" {{ isset($selectedMaintenanceMessage['business_number']) && $selectedMaintenanceMessage['business_number'] == 1 ? 'checked' : '' }} id="businessNumber"><span>{{ translate('Business_Number') }}</span></label>
                                <label class="k-chipchoice" for="businessEmail"><input class="visually-hidden" type="checkbox" name="business_email" value="1" {{ isset($selectedMaintenanceMessage['business_email']) && $selectedMaintenanceMessage['business_email'] == 1 ? 'checked' : '' }} id="businessEmail"><span>{{ translate('Business_Email') }}</span></label>
                            </div>
                        </fieldset>
                        <button type="button" id="seeLessToggle" class="k-btn k-btn--ghost maintenance-advance-feature-button">{{ translate('See_Less') }}</button>
                    </div>
                    <x-k.step-up id="maintenance-mode" action="store_switch" />
                    <x-k.step-up id="maintenance-mode-switch" action="store_switch" dialog />
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary maintenance-cancel-button" data-bs-dismiss="modal" id="cancelButton">{{ translate('Cancel') }}</button>
                <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="btn btn-primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('Save') }}</button>
            </div>
        </form>
    </div>
</div>
