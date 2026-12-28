@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 1])

@section('title', $say('is_the_server_ready'))

@section('content')
    @php($phpVersion = number_format((float)phpversion(), 2, '.', ''))
    <h1>{{ $say('is_the_server_ready') }}</h1>
    <p class="k-entry__lead">{{ $say('these_are_the_four_things_the_shop_needs') }}</p>

    <ul class="k-opening__checks">
        @if ($phpVersion >= 8.2)
            <li class="is-good"><i><x-k.icon name="check" :size="15" /></i><b>{{ $say('php_8_2_or_newer') }}</b></li>
        @else
            <li class="is-missing"><i><x-k.icon name="close" :size="15" /></i><b>{{ $say('php_8_2_or_newer') }}</b><span>{{ $say('the_server_runs_an_older_php', ['version' => phpversion()]) }}
                <a href="https://support.cpanel.net/hc/en-us/articles/360052624713-How-to-change-the-PHP-version-for-a-domain-in-cPanel-or-WHM" target="_blank" rel="noopener">{{ $say('how_to_change_it') }}</a></span></li>
        @endif
        @if ($permission['curl_enabled'])
            <li class="is-good"><i><x-k.icon name="check" :size="15" /></i><b>{{ $say('connections_to_other_services') }}</b></li>
        @else
            <li class="is-missing"><i><x-k.icon name="close" :size="15" /></i><b>{{ $say('connections_to_other_services') }}</b><span>{{ $say('curl_is_switched_off') }}</span></li>
        @endif
        @if ($permission['db_file_write_perm'])
            <li class="is-good"><i><x-k.icon name="check" :size="15" /></i><b>{{ $say('the_settings_file_can_be_written') }} <code dir="ltr">.env</code></b></li>
        @else
            <li class="is-missing"><i><x-k.icon name="close" :size="15" /></i><b>{{ $say('the_settings_file_cannot_be_written') }} <code dir="ltr">.env</code></b><span>{{ $say('let_the_server_write_this_file_then_look_again') }}</span></li>
        @endif
        @if ($permission['routes_file_write_perm'])
            <li class="is-good"><i><x-k.icon name="check" :size="15" /></i><b>{{ $say('the_file_of_the_addresses_can_be_written') }} <code dir="ltr">RouteServiceProvider.php</code></b></li>
        @else
            <li class="is-missing"><i><x-k.icon name="close" :size="15" /></i><b>{{ $say('the_file_of_the_addresses_cannot_be_written') }} <code dir="ltr">RouteServiceProvider.php</code></b><span>{{ $say('let_the_server_write_this_file_then_look_again') }}</span></li>
        @endif
    </ul>

    @if ($permission['curl_enabled'] == 1 && $permission['db_file_write_perm'] == 1 && $permission['routes_file_write_perm'] == 1 && $phpVersion >= 8.2)
        <a href="{{ route('step2') }}" class="k-entry__button">{{ $say('Continue') }}</a>
    @else
        <a href="{{ route('step1') }}" class="k-entry__button">{{ $say('look_again') }}</a>
    @endif
    <p class="k-opening__aside"><a href="https://docs.6amtech.com/docs-six-valley/intro/" target="_blank" rel="noopener">{{ $say('read_the_guide') }}</a></p>
@endsection
