@extends('layouts.admin.app')

@section('title', translate('Zender_Settings'))

@section('content')
    @php
        $defaultOtpMessage = 'Your verification code is {{otp}}';
        $isOn = (bool) old('enabled', $settings->enabled ?? false);
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Zender_Settings')" :subtitle="translate('Configure_Zender_for_OTP_delivery_via_SMS_or_WhatsApp.')" />

        @include('admin-views.integrations.partials._said')

        <form method="POST" action="{{ route('admin.zender.settings.update') }}" id="zender-form" data-k-code>
            @csrf
            @method('PUT')
            <section class="k-sends {{ $isOn && $missing === null ? 'is-lit' : '' }}">
                <span class="k-sends__mark" aria-hidden="true"><x-k.icon name="lock" :size="24" /></span>
                <div class="k-sends__said">
                    <h2>{{ $missing !== null ? translate('no_code_can_leave_yet') : ($isOn ? translate('codes_leave_through_zender') : translate('zender_is_ready_and_switched_off')) }}</h2>
                    <p>{{ $missing !== null ? $missing . '.' : ($isOn ? translate('it_is_asked_first_and_the_provider_answers_when_it_fails') : translate('codes_leave_through_the_other_providers_until_you_switch_it_on')) }}</p>
                </div>
                <label for="zender_enabled">
                    <input type="checkbox" class="k-switch" role="switch" name="enabled" value="1" id="zender_enabled" {{ $isOn ? 'checked' : '' }}>
                    <span>{{ translate('Enable_Zender_OTP') }}</span>
                </label>
            </section>

            <x-k.bench>
                <div class="k-pane k-sheet">
                    <x-k.part :title="translate('what_the_customer_is_told')">
                        <x-k.field :label="translate('OTP_Message')" for="zender_message" required>
                            <x-slot:beside><button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-code-in>{{ translate('put_the_code_here') }} <code dir="ltr">@{{otp}}</code></button></x-slot:beside>
                            <textarea name="message" id="zender_message" class="form-control" rows="3" dir="auto" required>{{ old('message', $settings->message ?? $defaultOtpMessage) }}</textarea>
                        </x-k.field>
                        <p class="k-field__hint" data-k-code-lost hidden>{{ translate('the_code_has_no_place_in_these_words_so_it_is_added_at_the_end') }}</p>
                        <x-k.field :label="translate('OTP_Expiration') . ' (' . translate('seconds') . ')'" for="zender_expire" :hint="translate('zender_does_not_read_this_figure_yet_a_code_lives_as_long_as_the_login_settings_say')" required>
                            <input type="number" name="expire" id="zender_expire" class="form-control" min="30" value="{{ old('expire', $settings->expire ?? 300) }}" required>
                        </x-k.field>
                    </x-k.part>

                    <x-k.part :title="translate('how_it_arrives')">
                        <div class="k-field">
                            <label class="k-field__label" for="zender_type" id="zender_type-name">{{ translate('OTP_Sending_Method') }}</label>
                            <select name="type" id="zender_type" class="form-control" required>
                                <option value="sms" {{ old('type', $settings->type ?? 'sms') === 'sms' ? 'selected' : '' }}>{{ translate('text_message') }}</option>
                                <option value="whatsapp" {{ old('type', $settings->type ?? 'sms') === 'whatsapp' ? 'selected' : '' }}>{{ translate('WhatsApp') }}</option>
                            </select>
                            <x-k.choose for="zender_type" look="words">
                                <x-k.choice value="sms">{{ translate('text_message') }}</x-k.choice>
                                <x-k.choice value="whatsapp">{{ translate('WhatsApp') }}</x-k.choice>
                            </x-k.choose>
                        </div>

                        <div id="sms-settings" class="k-code-way">
                            <div class="k-field">
                                <label class="k-field__label" for="sms_mode" id="sms_mode-name">{{ translate('SMS_Sending_Mode') }}</label>
                                <select name="mode" id="sms_mode" class="form-control">
                                    <option value="">{{ translate('Select_sending_mode') }}</option>
                                    <option value="devices" {{ old('mode', $settings->mode ?? '') === 'devices' ? 'selected' : '' }}>{{ translate('a_linked_android_phone') }}</option>
                                    <option value="credits" {{ old('mode', $settings->mode ?? '') === 'credits' ? 'selected' : '' }}>{{ translate('credit_at_a_gateway') }}</option>
                                </select>
                                <x-k.choose for="sms_mode" look="words">
                                    <x-k.choice value="devices">{{ translate('a_linked_android_phone') }}</x-k.choice>
                                    <x-k.choice value="credits">{{ translate('credit_at_a_gateway') }}</x-k.choice>
                                </x-k.choose>
                            </div>
                            <div id="device-settings" class="k-code-way k-code-way--two">
                                <x-k.field :label="translate('Device_ID')" for="zender_device" :hint="translate('Unique_ID_of_the_linked_Android_device.')">
                                    <input type="text" name="device" id="zender_device" class="form-control" placeholder="{{ translate('Enter_linked_device_ID') }}" value="{{ old('device', $settings->device ?? '') }}">
                                </x-k.field>
                                <x-k.field :label="translate('SIM_Slot')" for="zender_sim">
                                    <select name="sim" id="zender_sim" class="form-control">
                                        <option value="">{{ translate('Select_SIM') }}</option>
                                        <option value="1" {{ (string) old('sim', $settings->sim ?? '') === '1' ? 'selected' : '' }}>SIM 1</option>
                                        <option value="2" {{ (string) old('sim', $settings->sim ?? '') === '2' ? 'selected' : '' }}>SIM 2</option>
                                    </select>
                                </x-k.field>
                            </div>
                            <div id="gateway-settings">
                                <x-k.field :label="translate('Gateway_ID')" for="zender_gateway" :hint="translate('Partner_device_unique_ID_or_gateway_ID_used_for_credits_mode.')">
                                    <input type="text" name="gateway" id="zender_gateway" class="form-control" placeholder="{{ translate('Enter_Gateway_ID') }}" value="{{ old('gateway', $settings->gateway ?? '') }}">
                                </x-k.field>
                            </div>
                        </div>

                        <div id="whatsapp-settings" class="k-code-way k-code-way--two">
                            <x-k.field :label="translate('WhatsApp_Account_ID')" for="zender_account" :hint="translate('Unique_ID_of_the_WhatsApp_account_configured_in_Zender.')">
                                <input type="text" name="account" id="zender_account" class="form-control" placeholder="{{ translate('Enter_WhatsApp_Account_ID') }}" value="{{ old('account', $settings->account ?? '') }}">
                            </x-k.field>
                            <x-k.field :label="translate('Priority')" for="zender_priority" :hint="translate('Priority_mode_sends_the_WhatsApp_message_immediately.')">
                                <select name="priority" id="zender_priority" class="form-control">
                                    <option value="2" {{ (string) old('priority', $settings->priority ?? 2) === '2' ? 'selected' : '' }}>{{ translate('it_waits_its_turn') }}</option>
                                    <option value="1" {{ (string) old('priority', $settings->priority ?? 2) === '1' ? 'selected' : '' }}>{{ translate('at_once') }}</option>
                                </select>
                            </x-k.field>
                        </div>
                    </x-k.part>

                    <x-k.part :title="translate('where_zender_stands')">
                        <x-k.field :label="translate('base_url')" for="zender_base_url" required>
                            <input type="url" name="base_url" id="zender_base_url" class="form-control" dir="ltr" placeholder="https://otp.lynomia.com" value="{{ old('base_url', $settings->base_url ?? 'https://otp.lynomia.com') }}" required>
                            <span class="k-field__hint">{{ translate('codes_are_handed_over_at') }} <bdi dir="ltr" data-k-code-door data-sms="/api/send/sms" data-whatsapp="/api/send/whatsapp">/api/send/sms</bdi></span>
                        </x-k.field>
                        <x-k.field :label="translate('api_secret')" for="zender_secret">
                            <input type="password" name="secret" id="zender_secret" class="form-control" autocomplete="new-password" placeholder="{{ !empty($settings->secret) ? translate('Leave_blank_to_keep_current_secret') : translate('Enter_Zender_API_secret') }}">
                            <span class="k-field__hint">
                                @if (!empty($settings->secret))
                                    {{ translate('API_Secret_is_configured._Leave_this_field_blank_to_keep_the_current_secret.') }}
                                @else
                                    {{ translate('Enter_the_API_Secret_generated_from_your_Zender_API_Keys_page.') }}
                                @endif
                            </span>
                        </x-k.field>
                    </x-k.part>
                    <x-k.step-up id="zender" action="credential_change" class="k-part" />
                </div>
                <x-k.save>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('Save_Zender_Settings') }}</button>
                </x-k.save>

                <x-slot:side>
                    <x-k.look :title="translate('as_it_arrives')">
                        <x-k.texted :from="getWebConfig(name: 'company_name')" by="sms" data-k-code-phone>
                            <div class="k-bubble" data-k-code-bubble dir="auto"></div>
                        </x-k.texted>
                    </x-k.look>
                </x-slot:side>
            </x-k.bench>
        </form>

        <section class="k-pane k-reach k-codetrial">
            <h2>{{ translate('Test_OTP_Delivery') }}</h2>
            <p>{{ translate('the_trial_uses_the_saved_settings_and_sends_a_real_message_to_the_number') }} {{ $settings->type === 'sms' ? translate('a_text_message_carries_a_fixed_test_text_not_your_words') : '' }}</p>
            <form id="zender-test-form" class="k-reach__ask" data-url="{{ route('admin.zender.test') }}" data-sending="{{ translate('it_is_being_sent') }}" data-lost="{{ translate('Could_not_connect_to_the_server.') }}">
                @csrf
                <x-k.field :label="translate('phone_Number')" for="zender_test_phone" :hint="translate('Include_the_country_code.')">
                    <input type="text" id="zender_test_phone" class="form-control" dir="ltr" inputmode="tel" placeholder="+963XXXXXXXXX" required>
                </x-k.field>
                <button type="submit" class="k-btn k-btn--secondary" id="zender_test_button">{{ translate('Send_Test_OTP') }}</button>
            </form>
            <div id="zender-test-alert" role="status"></div>
        </section>
    </div>
@endsection
