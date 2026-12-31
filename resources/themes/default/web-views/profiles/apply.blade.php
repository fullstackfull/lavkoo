@extends('layouts.front-end.app')

@section('title', translate('a_page_of_your_own_here'))

@push('css_or_js')<meta name="robots" content="noindex">@endpush

@section('content')
    <x-lk.area name="forms" script />
    <x-lk.area name="people" />
    <div class="container lk-people lk-asks">
        <x-lk.page-head :title="translate('a_page_of_your_own_here')" :text="translate('recommend_the_products_you_use_and_the_shop_sells_and_sends_them')" :to="[translate('a_page_of_your_own_here') => null]" />
        <x-lk.pane class="lk-asks__form">
            @if ($isSent)
                <div role="status">
                    <h2>{{ translate('the_shop_has_what_you_wrote') }}</h2>
                    <p>{{ translate('when_the_shop_says_yes_you_get_a_link_to_choose_your_password') }}</p>
                    <x-lk.button kind="quiet" :href="route('home')">{{ translate('continue_shopping') }}</x-lk.button>
                </div>
            @else
                <form action="{{ route('profile.apply.send') }}" method="POST" data-lk-waits>
                    @csrf
                    <x-lk.field :label="translate('first_name')" for="ask-first" :error="$errors->first('f_name')"><input id="ask-first" name="f_name" type="text" maxlength="30" value="{{ old('f_name') }}" autocomplete="given-name" dir="auto" required></x-lk.field>
                    <x-lk.field :label="translate('last_name')" for="ask-last" :error="$errors->first('l_name')"><input id="ask-last" name="l_name" type="text" maxlength="30" value="{{ old('l_name') }}" autocomplete="family-name" dir="auto" required></x-lk.field>
                    <x-lk.field :label="translate('email')" for="ask-mail" :error="$errors->first('email')"><input id="ask-mail" name="email" type="email" maxlength="80" value="{{ old('email') }}" placeholder="name@example.com" autocomplete="email" dir="ltr" required></x-lk.field>
                    <x-lk.field :label="translate('what_describes_you_best')" for="ask-kind" :error="$errors->first('type_id')">
                        <x-lk.select><select id="ask-kind" name="type_id" required>@foreach ($kinds as $kind)<option value="{{ $kind->id }}" @selected((int) old('type_id') === $kind->id)>{{ app(\App\Services\Profiles\ProfileNames::class)->of($kind, 'one') }}</option>@endforeach</select></x-lk.select>
                    </x-lk.field>
                    @foreach ($networks as $network)
                        <x-lk.field :label="\App\Services\Profiles\SocialNetworks::called($network)" :for="'ask-' . $network" :icon="$network" :free="true" :hint="$loop->first ? translate('write_the_address_or_the_name_there') : null" :error="$errors->first('networks.' . $network)"><input id="ask-{{ $network }}" name="networks[{{ $network }}]" type="text" inputmode="url" maxlength="300" value="{{ old('networks.' . $network) }}" autocomplete="off" dir="ltr"></x-lk.field>
                    @endforeach
                    <x-lk.field class="is-whole" :label="translate('a_word_about_you')" for="ask-says" :free="true" :error="$errors->first('says')"><textarea id="ask-says" name="says" rows="4" maxlength="1000" dir="auto">{{ old('says') }}</textarea></x-lk.field>
                    <div class="lk-asks__trap" aria-hidden="true"><label>{{ translate('leave_this_field_empty') }}<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
                    <div class="is-whole lk-asks__send">
                        <small>{{ translate('the_shop_keeps_this_only_until_it_has_answered') }}</small>
                        <x-lk.button kind="main" type="submit" icon="send">{{ translate('send') }}</x-lk.button>
                    </div>
                </form>
            @endif
        </x-lk.pane>
    </div>
@endsection
