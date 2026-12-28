@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 2])

@section('title', $say('purchase_details'))

@section('content')
    <h1>{{ $say('purchase_details') }}</h1>
    <p class="k-entry__lead">{{ $say('your_name_at_codecanyon_and_the_code_of_the_purchase') }} <a href="https://help.market.envato.com/hc/en-us/articles/202822600-Where-Is-My-Purchase-Code-" target="_blank" rel="noopener">{{ $say('where_do_i_find_this') }}</a></p>

    <form method="POST" action="{{ route('purchase.code') }}">
        @csrf
        <div class="k-opening__pair">
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="person_name">{{ $say('full_name') }}</label></div>
                <div class="k-entry__input"><input type="text" id="person_name" class="form-control" name="name" autocomplete="name" required></div>
            </div>
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="person_email">{{ $say('email') }}</label></div>
                <div class="k-entry__input"><input type="email" id="person_email" class="form-control" name="email" autocomplete="email" placeholder="you@example.com" dir="ltr" required></div>
            </div>
            <div class="k-entry__field k-opening__whole">
                <div class="k-entry__label"><label for="username">{{ $say('codecanyon_username') }}</label></div>
                <div class="k-entry__input"><input type="text" id="username" class="form-control" name="username" autocomplete="off" dir="ltr" required></div>
                <span class="k-entry__hint">{{ $say('the_name_you_sign_in_with_at_codecanyon') }}</span>
            </div>
            <div class="k-entry__field k-opening__whole">
                <div class="k-entry__label"><label for="purchase_key">{{ $say('purchase_code') }}</label></div>
                <div class="k-entry__input"><input type="text" id="purchase_key" class="form-control" name="purchase_key" autocomplete="off" dir="ltr" placeholder="19xxxxxx-ca5c-49c2-83f6-696a738b0000" required></div>
            </div>
        </div>
        <button type="submit" class="k-entry__button">{{ $say('Continue') }}</button>
    </form>
@endsection
