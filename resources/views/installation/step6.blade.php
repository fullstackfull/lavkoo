@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 6])

@section('title', $say('the_shop_is_open'))

@section('content')
    @php($adminLoginUrl = getWebConfig(name: 'admin_login_url'))
    <h1>{{ $say('the_shop_is_open') }}</h1>
    <p class="k-entry__lead">{{ $say('these_settings_still_wait_for_you_in_the_panel') }}</p>

    <ul class="k-opening__ready">
        <li><x-k.icon name="store" :size="20" /><b>{{ $say('details_of_the_business') }}</b></li>
        <li><x-k.icon name="wallet" :size="20" /><b>{{ $say('payment_methods') }}</b></li>
        <li><x-k.icon name="mail" :size="20" /><b>{{ $say('sending_emails') }}</b></li>
        <li><x-k.icon name="message" :size="20" /><b>{{ $say('sending_text_messages') }}</b></li>
        <li><x-k.icon name="link" :size="20" /><b>{{ $say('connections_to_other_services') }}</b></li>
    </ul>

    <a href="{{ env('APP_URL') }}/login/{{ $adminLoginUrl }}" target="_blank" class="k-entry__button">{{ $say('enter_the_panel') }}</a>
    <a href="{{ env('APP_URL') }}" target="_blank" class="k-entry__button k-entry__button--quiet k-opening__second">{{ $say('see_the_shop') }}</a>
@endsection
