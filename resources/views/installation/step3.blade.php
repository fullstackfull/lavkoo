@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 3])

@section('title', $say('the_database'))

@section('content')
    <h1>{{ $say('the_database') }}</h1>
    <p class="k-entry__lead">{{ $say('the_four_details_from_your_hosting') }} <a href="https://docs.6amtech.com/docs-six-valley/admin-panel/install-on-server" target="_blank" rel="noopener">{{ $say('where_do_i_find_this') }}</a></p>

    @if (isset($error) || session()->has('error'))
        <p class="k-opening__said is-bad" role="alert">{{ $say('these_details_open_no_database') }}</p>
    @elseif (session()->has('success'))
        <p class="k-opening__said" role="status">{{ session('success') }}</p>
    @endif

    <form method="POST" action="{{ route('install.db') }}">
        @csrf
        <div class="k-opening__pair">
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="db_host">{{ $say('database_host') }}</label></div>
                <div class="k-entry__input"><input type="text" id="db_host" class="form-control" name="DB_HOST" value="{{ old('DB_HOST') }}" placeholder="localhost" autocomplete="off" dir="ltr" required></div>
                <input type="hidden" name="types[]" value="DB_HOST">
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="db_name">{{ $say('database_name') }}</label></div>
                <div class="k-entry__input"><input type="text" id="db_name" class="form-control" name="DB_DATABASE" value="{{ old('DB_DATABASE') }}" placeholder="my_shop" autocomplete="off" dir="ltr" required></div>
                <input type="hidden" name="types[]" value="DB_DATABASE">
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="db_user">{{ $say('database_user') }}</label></div>
                <div class="k-entry__input"><input type="text" id="db_user" class="form-control" name="DB_USERNAME" value="{{ old('DB_USERNAME') }}" autocomplete="off" dir="ltr" required></div>
                <input type="hidden" name="types[]" value="DB_USERNAME">
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="db_pass">{{ $say('database_password') }}</label></div>
                <div class="k-entry__input"><input type="password" id="db_pass" class="form-control" name="DB_PASSWORD" min="8" autocomplete="off" required><button type="button" class="togglePassword k-entry__eye" aria-label="{{ $say('show_or_hide_the_password') }}"><span class="eye"><x-k.icon name="eye" :size="20" /></span><span class="eye-off"><x-k.icon name="eye-off" :size="20" /></span></button></div>
            </div>
        </div>
        <button type="submit" class="k-entry__button">{{ $say('Continue') }}</button>
    </form>
@endsection
