@extends('layouts.admin.app')

@section('title', translate('authentication_security'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('authentication_security')" :subtitle="translate('the_bot_defence_on_your_sign_in_forms_and_how_a_customer_recovers_their_account') . '.'" :back="route('admin.settings.index')" :backLabel="translate('All_Settings')" />

        <form action="{{ route('admin.settings.authentication.update') }}" method="post" class="k-porter" data-k-bench data-k-porter>
            @csrf

            <section class="k-pane k-night k-stage k-porter__stage" data-k-follows="status">
                <div class="k-porter__said">
                    <h2 data-k-when="status=1">{{ translate('whoever_looks_like_a_machine_is_turned_away') }}</h2>
                    <h2 data-k-when="status=0">{{ translate('everybody_reaches_the_sign_in_and_only_the_number_of_tries_is_counted') }}</h2>
                    @if (!$enforced)
                        <p data-k-when="status=0">
                            {{ translate('while_this_is_off_the_sign_in_forms_are_protected_by_rate_limiting_alone') }}.
                            {{ translate('the_limit_is_on_the_operating_rules_page_under_access_policy') }}.
                        </p>
                    @endif
                </div>
                {{-- They come to the door one behind the other, the most machine first: whoever stands before the post is not let through. --}}
                <div class="k-porter__way" aria-hidden="true">
                    <div class="k-porter__line">
                        @foreach (range(0, 10) as $place)
                            @php($human = $place / 10)
                            <svg class="k-porter__one" viewBox="0 0 40 58" data-k-score="{{ $human }}" style="--k-human: {{ $place * 10 }}%">
                                @if ($human < .5)<path class="is-line" d="M20 9V3" /><circle cx="20" cy="3" r="2.4" />@endif
                                <rect x="7" y="9" width="26" height="25" rx="{{ 3 + 10 * $human }}" />
                                <path d="M4 58v-8a{{ 4 + 8 * $human }} {{ 4 + 8 * $human }} 0 0 1 {{ 4 + 8 * $human }}-{{ 4 + 8 * $human }}h{{ 24 - 16 * $human }}a{{ 4 + 8 * $human }} {{ 4 + 8 * $human }} 0 0 1 {{ 4 + 8 * $human }} {{ 4 + 8 * $human }}v8z" transform="translate(0 {{ 4 * $human }})" />
                                <g class="is-face"><rect x="13" y="18" width="4" height="4" rx="{{ 2 * $human }}" /><rect x="23" y="18" width="4" height="4" rx="{{ 2 * $human }}" /><path class="is-line" d="M15 27q5 {{ 5 * $human }} 10 0" /></g>
                            </svg>
                        @endforeach
                        <span class="k-porter__post"><b class="k-num" data-k-mirror="recaptcha_minimum_score"></b></span>
                    </div>
                    <x-k.scene name="door" :height="150" class="k-porter__door" />
                    <p class="k-porter__ends"><span>{{ translate('a_machine') }}</span><span>{{ translate('a_human') }}</span></p>
                </div>
            </section>

            <div class="k-pane k-sheet">
                <x-k.part :title="translate('recaptcha')" :lead="translate('applies_to_every_sign_in_and_password_reset_form_admin_vendor_and_customer') . '.'">
                    <div class="k-fields k-part__fields">
                        <x-k.field :label="translate('status')" for="recaptcha-status">
                            <select id="recaptcha-status" name="status" class="form-control">
                                <option value="0" {{ (int) ($recaptcha['status'] ?? 0) === 0 ? 'selected' : '' }}>{{ translate('it_is_off') }}</option>
                                <option value="1" {{ (int) ($recaptcha['status'] ?? 0) === 1 ? 'selected' : '' }}>{{ translate('it_is_on') }}</option>
                            </select>
                            <x-k.choose for="recaptcha-status" look="words" :label="translate('status')">
                                <x-k.choice value="1">{{ translate('it_is_on') }}</x-k.choice>
                                <x-k.choice value="0">{{ translate('it_is_off') }}</x-k.choice>
                            </x-k.choose>
                            <p class="k-field__hint">{{ translate('on_the_shop_now') }}: {{ $enforced ? translate('enforced') : translate('not_enforced') }}</p>
                            <p class="k-note"><x-k.icon name="alert" :size="18" /> {{ translate('no_sign_in_page_draws_this_check_yet_so_nobody_could_sign_in_while_it_is_on') }}</p>
                        </x-k.field>
                        <x-k.field :label="translate('lowest_score_let_through')" for="recaptcha-score" :hint="translate('higher_turns_away_more_bots_and_more_people') . '.'">
                            <input id="recaptcha-score" name="recaptcha_minimum_score" type="number" step="0.01" min="0" max="1"
                                   class="form-control" value="{{ old('recaptcha_minimum_score', $minimumScore) }}">
                        </x-k.field>
                        <x-k.field :label="translate('site_Key')" for="recaptcha-site-key">
                            <input id="recaptcha-site-key" name="site_key" class="form-control" dir="ltr" maxlength="191"
                                   value="{{ old('site_key', $recaptcha['site_key'] ?? '') }}">
                        </x-k.field>
                        <x-k.field :label="translate('secret_key')" for="recaptcha-secret-key">
                            <input id="recaptcha-secret-key" name="secret_key" class="form-control" dir="ltr" maxlength="191"
                                   value="{{ old('secret_key', $recaptcha['secret_key'] ?? '') }}">
                        </x-k.field>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('customer_password_recovery')" :lead="translate('the_vendor_and_delivery_man_equivalents_are_on_their_own_settings_pages') . '.'">
                    <x-k.field :label="translate('send_the_reset_through')" for="reset-channel" :hint="translate('this_value_is_also_shipped_to_the_mobile_apps_in_the_config_payload_so_they_ask_for_the_same_thing_the_website_does') . '.'">
                        <select id="reset-channel" name="forgot_password_verification" class="form-control">
                            <option value="email" {{ $resetChannel === 'email' ? 'selected' : '' }}>{{ translate('email') }}</option>
                            <option value="phone" {{ $resetChannel === 'phone' ? 'selected' : '' }}>{{ translate('sms_otp') }}</option>
                        </select>
                        <x-k.choose for="reset-channel" :label="translate('send_the_reset_through')">
                            <x-k.choice value="email" scene="bell" :more="translate('a_link_arrives_in_the_mail_of_the_customer')">{{ translate('email') }}</x-k.choice>
                            <x-k.choice value="phone" scene="chat" :more="translate('a_number_arrives_on_the_phone_and_is_typed_in')">{{ translate('sms_otp') }}</x-k.choice>
                        </x-k.choose>
                    </x-k.field>
                </x-k.part>

                <x-k.step-up id="authentication" action="credential_change" class="k-rules__proof" />
                <x-k.save><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
            </div>
        </form>
    </div>
@endsection
