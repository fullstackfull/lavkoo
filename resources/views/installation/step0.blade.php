@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 0])

@section('title', $say('opening_the_shop'))

@section('content')
    <h1>{{ $say('opening_the_shop') }}</h1>
    <p class="k-entry__lead">{{ $say('have_these_four_details_of_the_database_ready') }}</p>

    <ul class="k-opening__ready">
        <li><x-k.icon name="globe" :size="20" /><b>{{ $say('database_host') }}</b></li>
        <li><x-k.icon name="layers" :size="20" /><b>{{ $say('database_name') }}</b></li>
        <li><x-k.icon name="user" :size="20" /><b>{{ $say('database_user') }}</b></li>
        <li><x-k.icon name="lock" :size="20" /><b>{{ $say('database_password') }}</b></li>
    </ul>
    <p class="k-opening__aside">{{ $say('your_hosting_shows_them_where_it_keeps_the_databases') }}
        <a href="https://docs.6amtech.com/docs-six-valley/admin-panel/install-on-server" target="_blank" rel="noopener">{{ $say('where_do_i_find_this') }}</a></p>

    <a href="{{ route('step1') }}" class="k-entry__button">{{ $say('Lets_Start') }}</a>
@endsection
