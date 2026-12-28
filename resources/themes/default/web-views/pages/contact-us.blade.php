@extends('layouts.front-end.app')

@section('title', translate('contact_us'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@push('says_mistakes_itself') 1 @endpush

@php
    $telephone = app(\App\Services\Storefront\MarketSupportTelephone::class)->shown();
    $whatsapp = getWebConfig(name: 'whatsapp');
    $email = getWebConfig(name: 'company_email');
    $address = getWebConfig(name: 'shop_address');
    // The letter that was just sent is answered where it lay, and no longer by a message that flies over the page.
    $said = collect(session('toastr::messages', []));
    $isSent = $said->contains('type', 'success') && url()->previous() === url()->current();
    if ($isSent) {
        session()->now('toastr::messages', $said->where('type', '!=', 'success')->values()->all());
    }
@endphp

@section('content')
    <x-lk.area name="forms" script />
    <x-lk.area name="pages" script />
    <div class="container lk-reach" data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
        <header class="lk-reach__head">
            <h1>{{ translate('talk_to_us_as_you_like') }}</h1>
            <p>{{ translate('a_call_a_chat_or_a_letter_people_of_the_shop_answer') }}</p>
        </header>

        <ul class="lk-reach__ways">
            @if ($telephone)
                <li><a class="lk-reach__way" href="{{ 'tel:' . $telephone }}"><x-lk.icon name="phone" /><span>{{ translate('call_us') }}<b dir="ltr">{{ $telephone }}</b></span></a></li>
            @endif
            @if ($whatsapp && ($whatsapp['status'] ?? 0) == 1 && !empty($whatsapp['phone']))
                <li><a class="lk-reach__way" href="https://wa.me/{{ $whatsapp['phone'] }}" target="_blank" rel="noopener"><i class="lk-i lk-i-whatsapp" aria-hidden="true"></i><span>{{ translate('WhatsApp') }}<b>{{ translate('Chat_with_us_on_WhatsApp') }}</b></span></a></li>
            @endif
            @if ($email)
                <li><a class="lk-reach__way" href="{{ 'mailto:' . $email }}"><x-lk.icon name="mail" /><span>{{ translate('email') }}<b dir="ltr">{{ $email }}</b></span></a></li>
            @endif
            <li><a class="lk-reach__way" href="{{ auth('customer')->check() ? route('account-tickets') : route('customer.auth.login') }}"><x-lk.icon name="help" /><span>{{ translate('something_wrong_with_an_order') }}<b>{{ translate('open_a_support_ticket') }}</b></span></a></li>
            @if ($address)
                <li><span class="lk-reach__way"><x-lk.icon name="pin" /><span>{{ translate('Address') }}<b>{{ $address }}</b></span></span></li>
            @endif
        </ul>

        <section class="lk-letter for-send-message" aria-labelledby="letter-title">
            <svg class="lk-letter__stamp" viewBox="0 0 104 124" aria-hidden="true"><rect x="5" y="5" width="94" height="114" fill="none" stroke-width="10" stroke-dasharray="0 9.45" stroke-linecap="round"/><rect x="5" y="5" width="94" height="114"/><g fill="none" stroke-width="4.5"><circle cx="41" cy="60" r="19"/><circle cx="63" cy="60" r="19"/></g></svg>
            <svg class="lk-letter__mark" viewBox="0 0 190 100" fill="none" stroke-width="2.4" aria-hidden="true"><circle cx="50" cy="50" r="42"/><circle cx="50" cy="50" r="32"/><path d="M92 26q12-9 24 0t24 0 24 0 24 0M97 42q12-9 24 0t24 0 24 0 18 0M97 58q12-9 24 0t24 0 24 0 18 0M92 74q12-9 24 0t24 0 24 0 24 0"/><path d="M34 50h32M50 34v32" /></svg>
            @if ($isSent)
                <div class="lk-letter__sent" role="status">
                    <h2 id="letter-title">{{ translate('your_letter_has_reached_us') }}</h2>
                    <p>{{ translate('we_read_it_and_answer_to_the_mail_address_you_wrote') }}</p>
                    <x-lk.button kind="quiet" :href="route('contacts')">{{ translate('write_another_letter') }}</x-lk.button>
                </div>
            @else
                <h2 id="letter-title">{{ translate('write_us_a_letter') }}</h2>
                <form action="{{ route('contact.store') }}" method="POST" id="contact-form" data-lk-waits>
                    @csrf
                    <x-lk.field :label="translate('your_name')" for="cf-name" :error="$errors->first('name')">
                        <input id="cf-name" class="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('email_address')" for="cf-email" :error="$errors->first('email')">
                        <input id="cf-email" class="email" name="email" type="email" value="{{ old('email') }}" placeholder="name@example.com" autocomplete="email" dir="ltr" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('your_phone')" for="cf-phone" :error="$errors->first('mobile_number')">
                        <input id="cf-phone" class="mobile_number phone-input-with-country-picker" type="tel" value="{{ old('mobile_number') }}" name="mobile_number" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('what_is_it_about')" for="cf-subject" :error="$errors->first('subject')">
                        <input id="cf-subject" class="subject" type="text" dir="auto" name="subject" value="{{ old('subject') }}" required>
                    </x-lk.field>
                    <x-lk.field class="lk-letter__text" :label="translate('message')" for="cf-message" :error="$errors->first('message')">
                        <textarea id="cf-message" class="message" dir="auto" name="message" rows="6" required>{{ old('message') }}</textarea>
                    </x-lk.field>
                    <div class="lk-letter__foot">
                        <p class="lk-letter__signed" data-lk-signed="{{ translate('with_greetings') }}" aria-hidden="true"></p>
                        <x-lk.button kind="main" type="submit" id="contact-form-btn" icon="send">{{ translate('send_the_letter') }}</x-lk.button>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
