@extends('layouts.admin.app')

@section('title', translate('Zender_Settings'))

@section('content')

@php
    $defaultOtpMessage = 'Your verification code is {{otp}}';
@endphp

<div class="content container-fluid">

    {{-- Page Header --}}
    <div class="mb-4">
        <h1 class="page-header-title">
            {{ translate('Zender_Settings') }}
        </h1>

        <p class="text-muted">
            {{ translate('Configure_Zender_for_OTP_delivery_via_SMS_or_WhatsApp.') }}
        </p>
    </div>


    {{-- Success Message --}}
    @if (session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif


    {{-- Error Message --}}
    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif


    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    <div class="card">

        {{-- Card Header --}}
        <div class="card-header">
            <div>
                <h4 class="mb-1">
                    {{ translate('Zender_OTP_Integration') }}
                </h4>

                <span class="text-muted">
                    {{ translate('Configure_your_Zender_connection_and_OTP_sending_method.') }}
                </span>
            </div>
        </div>


        <div class="card-body">

            <form
                method="POST"
                action="{{ route('admin.zender.settings.update') }}"
            >

                @csrf
                @method('PUT')


                {{-- Enable / Disable --}}
                <div class="form-group mb-4">

                    <div class="form-check">

                        <input
                            type="checkbox"
                            class="form-check-input"
                            name="enabled"
                            value="1"
                            id="zender_enabled"
                            {{ old('enabled', $settings->enabled ?? false) ? 'checked' : '' }}
                        >

                        <label
                            class="form-check-label"
                            for="zender_enabled"
                        >
                            {{ translate('Enable_Zender_OTP') }}
                        </label>

                    </div>

                    <small class="text-muted">
                        {{ translate('Enable_or_disable_OTP_delivery_through_Zender.') }}
                    </small>

                </div>


                <hr>


                {{-- Base URL --}}
                <div class="form-group mb-4">

                    <label class="form-label">
                        {{ translate('base_url') }}
                    </label>

                    <input
                        type="url"
                        name="base_url"
                        class="form-control"
                        placeholder="https://otp.lynomia.com"
                        value="{{ old('base_url', $settings->base_url ?? 'https://otp.lynomia.com') }}"
                        required
                    >

                    <small class="text-muted">
                        {{ translate('Zender_installation_URL._OTP_requests_will_be_sent_to') }}
                        <strong>/api/send/otp</strong>.
                    </small>

                </div>


                {{-- API Secret --}}
                <div class="form-group mb-4">

                    <label class="form-label">
                        {{ translate('api_secret') }}
                    </label>

                    <input
                        type="password"
                        name="secret"
                        class="form-control"
                        autocomplete="new-password"
                        placeholder="{{ !empty($settings->secret) ? translate('Leave_blank_to_keep_current_secret') : translate('Enter_Zender_API_secret') }}"
                    >

                    @if (!empty($settings->secret))

                        <small class="text-success">
                            {{ translate('API_Secret_is_configured._Leave_this_field_blank_to_keep_the_current_secret.') }}
                        </small>

                    @else

                        <small class="text-muted">
                            {{ translate('Enter_the_API_Secret_generated_from_your_Zender_API_Keys_page.') }}
                        </small>

                    @endif

                </div>


                <hr>


                {{-- Sending Type --}}
                <div class="form-group mb-4">

                    <label class="form-label">
                        {{ translate('OTP_Sending_Method') }}
                    </label>

                    <select
                        name="type"
                        id="zender_type"
                        class="form-control"
                        required
                    >

                        <option
                            value="sms"
                            {{ old('type', $settings->type ?? 'sms') === 'sms' ? 'selected' : '' }}
                        >
                            SMS
                        </option>

                        <option
                            value="whatsapp"
                            {{ old('type', $settings->type ?? 'sms') === 'whatsapp' ? 'selected' : '' }}
                        >
                            WhatsApp
                        </option>

                    </select>

                    <small class="text-muted">
                        {{ translate('Choose_how_OTP_messages_should_be_delivered.') }}
                    </small>

                </div>


                {{-- OTP Message --}}
                <div class="form-group mb-4">

                    <label class="form-label">
                        {{ translate('OTP_Message') }}
                    </label>

                    <textarea
                        name="message"
                        class="form-control"
                        rows="3"
                        required
                    >{{ old('message', $settings->message ?? $defaultOtpMessage) }}</textarea>

                    <small class="text-muted">
                        {{ translate('Use') }} <strong>@{{otp}}</strong> {{ translate('where_you_want_the_OTP_code_to_appear.') }}
                    </small>

                </div>


                {{-- Expiration --}}
                <div class="form-group mb-4">

                    <label class="form-label">
                        {{ translate('OTP_Expiration') }}
                    </label>

                    <div class="input-group">

                        <input
                            type="number"
                            name="expire"
                            class="form-control"
                            min="30"
                            value="{{ old('expire', $settings->expire ?? 300) }}"
                            required
                        >

                        <span class="input-group-text">
                            {{ translate('seconds') }}
                        </span>

                    </div>

                    <small class="text-muted">
                        {{ translate('Default_is_300_seconds_(5_minutes).') }}
                    </small>

                </div>


                {{--
                |--------------------------------------------------------------------------
                | SMS Settings
                |--------------------------------------------------------------------------
                --}}

                <div id="sms-settings">

                    <hr>

                    <h5 class="mb-3">
                        {{ translate('SMS_Settings') }}
                    </h5>


                    {{-- SMS Mode --}}
                    <div class="form-group mb-4">

                        <label class="form-label">
                            {{ translate('SMS_Sending_Mode') }}
                        </label>

                        <select
                            name="mode"
                            id="sms_mode"
                            class="form-control"
                        >

                            <option value="">
                                {{ translate('Select_sending_mode') }}
                            </option>

                            <option
                                value="devices"
                                {{ old('mode', $settings->mode ?? '') === 'devices' ? 'selected' : '' }}
                            >
                                Linked Android Device
                            </option>

                            <option
                                value="credits"
                                {{ old('mode', $settings->mode ?? '') === 'credits' ? 'selected' : '' }}
                            >
                                Credits / Gateway
                            </option>

                        </select>

                        <small class="text-muted">
                            {{ translate('Choose_whether_SMS_messages_are_sent_through_a_linked_device_or_Zender_credits.') }}
                        </small>

                    </div>


                    {{-- Device Settings --}}
                    <div id="device-settings">

                        <div class="form-group mb-4">

                            <label class="form-label">
                                {{ translate('Device_ID') }}
                            </label>

                            <input
                                type="text"
                                name="device"
                                class="form-control"
                                placeholder="{{ translate('Enter_linked_device_ID') }}"
                                value="{{ old('device', $settings->device ?? '') }}"
                            >

                            <small class="text-muted">
                                {{ translate('Unique_ID_of_the_linked_Android_device.') }}
                            </small>

                        </div>


                        {{-- SIM --}}
                        <div class="form-group mb-4">

                            <label class="form-label">
                                {{ translate('SIM_Slot') }}
                            </label>

                            <select
                                name="sim"
                                class="form-control"
                            >

                                <option value="">
                                    {{ translate('Select_SIM') }}
                                </option>

                                <option
                                    value="1"
                                    {{ (string) old('sim', $settings->sim ?? '') === '1' ? 'selected' : '' }}
                                >
                                    SIM 1
                                </option>

                                <option
                                    value="2"
                                    {{ (string) old('sim', $settings->sim ?? '') === '2' ? 'selected' : '' }}
                                >
                                    SIM 2
                                </option>

                            </select>

                        </div>

                    </div>


                    {{-- Gateway Settings --}}
                    <div id="gateway-settings">

                        <div class="form-group mb-4">

                            <label class="form-label">
                                {{ translate('Gateway_ID') }}
                            </label>

                            <input
                                type="text"
                                name="gateway"
                                class="form-control"
                                placeholder="{{ translate('Enter_Gateway_ID') }}"
                                value="{{ old('gateway', $settings->gateway ?? '') }}"
                            >

                            <small class="text-muted">
                                {{ translate('Partner_device_unique_ID_or_gateway_ID_used_for_credits_mode.') }}
                            </small>

                        </div>

                    </div>

                </div>


                {{--
                |--------------------------------------------------------------------------
                | WhatsApp Settings
                |--------------------------------------------------------------------------
                --}}

                <div id="whatsapp-settings">

                    <hr>

                    <h5 class="mb-3">
                        {{ translate('WhatsApp_Settings') }}
                    </h5>


                    {{-- WhatsApp Account --}}
                    <div class="form-group mb-4">

                        <label class="form-label">
                            {{ translate('WhatsApp_Account_ID') }}
                        </label>

                        <input
                            type="text"
                            name="account"
                            class="form-control"
                            placeholder="{{ translate('Enter_WhatsApp_Account_ID') }}"
                            value="{{ old('account', $settings->account ?? '') }}"
                        >

                        <small class="text-muted">
                            {{ translate('Unique_ID_of_the_WhatsApp_account_configured_in_Zender.') }}
                        </small>

                    </div>


                    {{-- Priority --}}
                    <div class="form-group mb-4">

                        <label class="form-label">
                            {{ translate('Priority') }}
                        </label>

                        <select
                            name="priority"
                            class="form-control"
                        >

                            <option
                                value="2"
                                {{ (string) old('priority', $settings->priority ?? 2) === '2' ? 'selected' : '' }}
                            >
                                Normal
                            </option>

                            <option
                                value="1"
                                {{ (string) old('priority', $settings->priority ?? 2) === '1' ? 'selected' : '' }}
                            >
                                Priority / Immediate
                            </option>

                        </select>

                        <small class="text-muted">
                            {{ translate('Priority_mode_sends_the_WhatsApp_message_immediately.') }}
                        </small>

                    </div>

                </div>


                <hr>


                <x-k.step-up id="zender" action="credential_change" />

                {{-- Save Button --}}
                <div class="d-flex justify-content-end">

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        {{ translate('Save_Zender_Settings') }}
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
<hr class="my-4">

<div class="row g-3">

    <div class="col-md-8">

        <h5 class="mb-2">
            {{ translate('Test_OTP_Delivery') }}
        </h5>

        <p class="text-muted">
            {{ translate('Enter_a_phone_number_in_E.164_format_and_send_a_test_OTP_using_the_currently_saved_Zender_settings.') }}
        </p>

        <div id="zender-test-alert"></div>

        <form id="zender-test-form">

            @csrf

            <div class="form-group mb-3">

                <label class="form-label">
                    {{ translate('phone_Number') }}
                </label>

                <input
                    type="text"
                    id="zender_test_phone"
                    class="form-control"
                    placeholder="+963XXXXXXXXX"
                    required
                >

                <small class="text-muted">
                    {{ translate('Use_E.164_format,_for_example_+963XXXXXXXXX.') }}
                </small>

            </div>

            <button
                type="submit"
                class="btn btn-outline-primary"
                id="zender_test_button"
            >
                {{ translate('Send_Test_OTP') }}
            </button>

        </form>

    </div>

</div>

{{-- Dynamic Settings --}}
<script>


const testForm = document.getElementById('zender-test-form');
const testPhone = document.getElementById('zender_test_phone');
const testButton = document.getElementById('zender_test_button');
const testAlert = document.getElementById('zender-test-alert');

if (testForm) {

    testForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        const phone = testPhone.value.trim();

        if (!phone) {
            return;
        }

        testButton.disabled = true;
        testButton.innerText = inTheirWords('Sending...');

        testAlert.innerHTML = '';

        try {

            const response = await fetch(
                "{{ route('admin.zender.test') }}",
                {
                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },

                    body: JSON.stringify({
                        phone: phone
                    })
                }
            );

            const data = await response.json();

            if (response.ok && data.success) {

                testAlert.innerHTML = `
                    <div class="alert alert-success">
                        ${data.message ?? 'Test OTP sent successfully.'}
                    </div>
                `;

            } else {

                let message =
                    data.message ??
                    'Failed to send test OTP.';

                if (data.data && typeof data.data === 'object') {
                    message += '<br><small>' +
                        JSON.stringify(data.data) +
                        '</small>';
                }

                testAlert.innerHTML = `
                    <div class="alert alert-danger">
                        ${message}
                    </div>
                `;

            }

        } catch (error) {

            testAlert.innerHTML = `
                <div class="alert alert-danger">
                    Could not connect to the server.
                </div>
            `;

        } finally {

            testButton.disabled = false;
            testButton.innerText = inTheirWords('Send Test OTP');

        }

    });

}
document.addEventListener('DOMContentLoaded', function () {

    const type = document.getElementById('zender_type');
    const smsSettings = document.getElementById('sms-settings');
    const whatsappSettings = document.getElementById('whatsapp-settings');

    const smsMode = document.getElementById('sms_mode');
    const deviceSettings = document.getElementById('device-settings');
    const gatewaySettings = document.getElementById('gateway-settings');


    function updateSendingType() {

        if (type.value === 'sms') {

            smsSettings.style.display = 'block';
            whatsappSettings.style.display = 'none';

        } else {

            smsSettings.style.display = 'none';
            whatsappSettings.style.display = 'block';

        }

    }


    function updateSmsMode() {

        if (smsMode.value === 'devices') {

            deviceSettings.style.display = 'block';
            gatewaySettings.style.display = 'none';

        } else if (smsMode.value === 'credits') {

            deviceSettings.style.display = 'none';
            gatewaySettings.style.display = 'block';

        } else {

            deviceSettings.style.display = 'none';
            gatewaySettings.style.display = 'none';

        }

    }


    type.addEventListener('change', updateSendingType);
    smsMode.addEventListener('change', updateSmsMode);

    updateSendingType();
    updateSmsMode();

});
</script>

@endsection