@extends('layouts.admin.app')

@section('title', translate('social_Media'))

@php
    $whatsapp = getWebConfig('whatsapp');
    $isDemo = config('app.mode') == 'demo';
    // The names of the houses as they write them themselves, and their marks.
    $houses = [
        'google' => ['name' => 'Google', 'mark' => 'google-logo.png'],
        'facebook' => ['name' => 'Facebook', 'mark' => 'facebook.png'],
        'apple' => ['name' => 'Apple', 'mark' => 'apple.png'],
        'twitter' => ['name' => 'X', 'mark' => 'twitter.png'],
    ];
    $doorIsOpen = (int) (loginConfigList(key: 'login_options')['social_login'] ?? 0) === 1;
    $chosen = loginConfigList(key: 'social_media_for_login');
    $keysOf = [];
    foreach (is_array($google = getWebConfig(name: 'social_login')) ? $google : [] as $service) {
        $keysOf[$service['login_medium']] = ['service' => $service, 'isApple' => false, 'hasKeys' => filled($service['client_id'] ?? '') && filled($service['client_secret'] ?? '')];
    }
    foreach (is_array($apple = getWebConfig(name: 'apple_login')) ? $apple : [] as $service) {
        $keysOf[$service['login_medium']] = ['service' => $service, 'isApple' => true, 'hasKeys' => filled($service['client_id'] ?? '') && filled($service['team_id'] ?? '') && filled($service['key_id'] ?? '')];
    }
    $onTheDoor = array_filter(array_keys($keysOf), fn ($house) => $doorIsOpen && (int) ($chosen[$house] ?? 0) === 1);
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('sign_in_and_chat_of_the_shop')" />
        @include('admin-views.third-party._third-party-others-menu')

        <section class="k-pane k-night k-stage k-entrance" aria-labelledby="k-entrance-name">
            <div class="k-entrance__said">
                <h2 id="k-entrance-name">{{ $onTheDoor ? translate('customers_come_in_with_one_touch') : translate('the_door_asks_for_a_number_or_a_password_only') }}</h2>
                <p>{{ translate('configure_social_login_options_so_customers_can_sign_in_with_their_social_media.') }}</p>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.system-setup.login-settings.customer-login-setup') }}"><x-k.icon name="sliders" :size="16" />{{ translate('choose_the_buttons_of_the_door') }}</a>
            </div>
            <figure class="k-entrance__arch" aria-label="{{ translate('what_customers_see') }}">
                <span class="k-entrance__logo">LAVKOO</span>
                <b>{{ translate('Login') }}</b>
                <i class="k-entrance__bar"></i><i class="k-entrance__bar"></i><i class="k-entrance__bar is-button"></i>
                @if ($keysOf)
                    <span class="k-entrance__or">{{ translate('or') }}</span>
                    <span class="k-entrance__knobs">
                        @foreach ($keysOf as $house => $keys)
                            <span @class(['is-off' => ! in_array($house, $onTheDoor, true)]) title="{{ $houses[$house]['name'] ?? ucfirst($house) }}"><img src="{{ dynamicAsset(path: 'public/assets/back-end/img/' . ($houses[$house]['mark'] ?? 'google-logo.png')) }}" alt=""></span>
                        @endforeach
                    </span>
                @endif
                @if (($whatsapp['status'] ?? 0) == 1)
                    <figcaption class="k-entrance__chat"><x-k.icon name="message" :size="18" /><span><b dir="ltr">{{ $isDemo ? '' : ($whatsapp['phone'] ?? '') }}</b>{{ translate('WhatsApp') }}</span></figcaption>
                @endif
            </figure>
        </section>

        <x-k.part :title="translate('Social_Media_Login')" :lead="translate('each_house_gives_you_two_keys_and_asks_for_the_address_it_sends_the_customer_back_to')" id="k-houses">
            <div class="k-houses">
                @forelse ($keysOf as $house => $keys)
                    @include('admin-views.third-party.social-login._house', ['house' => $house, 'name' => $houses[$house]['name'] ?? ucfirst($house), 'mark' => $houses[$house]['mark'] ?? null, 'service' => $keys['service'], 'isApple' => $keys['isApple'], 'hasKeys' => $keys['hasKeys'], 'isOnTheDoor' => in_array($house, $onTheDoor, true)])
                @empty
                    <x-k.empty scene="door" :title="translate('no_house_is_installed_for_signing_in')" />
                @endforelse
            </div>
        </x-k.part>

        <x-k.part :title="translate('social_media_chat')" :lead="translate('setup_social_media_chatting_feature_for_customer_easy_to_talk_to_you')" id="k-chat">
            <form action="{{ route('admin.third-party.social-media-chat.update',['whatsapp']) }}" method="post" class="k-talk">
                @csrf
                <x-k.scene name="chat" :height="96" />
                <div class="k-talk__form">
                    <div class="k-talk__head">
                        <div><h3>{{ translate('WhatsApp') }}</h3><p>{{ translate('provide_a_whatsapp_number_where_customer_can_chat_with_you') }}.</p></div>
                        <label class="switcher" for="whatsapp-id">
                            <input
                               class="switcher_input custom-modal-plugin"
                               type="checkbox" value="1" name="status"
                               id="whatsapp-id"
                               {{ isset($whatsapp['status']) && $whatsapp['status'] == 1 ? 'checked' : '' }}
                               data-modal-type="input-change"
                               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/social/whatsapp-on.png') }}"
                               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/social/whatsapp-off.png') }}"
                               data-on-title="{{ translate('want_to_turn_ON_WhatsApp_as_social_media_chat_option').'?'}}"
                               data-off-title="{{ translate('want_to_turn_OFF_WhatsApp_as_social_media_chat_option').'?'}}"
                               data-on-message="<p>{{ translate('if_enabled,WhatsApp_chatting_option_will_be_available_in_the_system') }}</p>"
                               data-off-message="<p>{{ translate('if_enabled,WhatsApp_chatting_option_will_be_hidden_from_the_system') }}</p>"
                               data-on-button-text="{{ translate('turn_on') }}"
                               data-off-button-text="{{ translate('turn_off') }}">
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                    @if($whatsapp)
                        <x-k.field :label="translate('whatsapp_number')" for="phone" :hint="translate('provide_a_WhatsApp_number_without_country_code')">
                            <input type="tel" id="phone" name="phone" class="form-control" value="{{ $whatsapp['phone'] }}" placeholder="{{ translate('Type your number') }}">
                        </x-k.field>
                        <p class="k-leg__rule">{{ translate('your_country_code_are_already_selected_based_on_your_business_country_that_you_selected_in') }} <a href="{{ route('admin.business-settings.web-config.index') }}" target="_blank">{{ translate('Business_Information') }}</a>.</p>
                        <div class="k-talk__ways">
                            <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                            <button type="{{ $isDemo ? 'button' : 'submit' }}" class="k-btn k-btn--primary {{ $isDemo ? 'call-demo-alert' : '' }}">{{ translate('save') }}</button>
                        </div>
                    @else
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('configure') }}</button>
                    @endif
                </div>
            </form>
        </x-k.part>
    </div>
    @include('admin-views.third-party.social-login._how-the-keys-are-fetched')
    @include("layouts.admin.partials.offcanvas._3rd-party-login-setup")
@endsection
