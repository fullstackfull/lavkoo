@extends('layouts.admin.app')

@section('title', translate('doors_of_the_house'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('doors_of_the_house')" />
        @include('admin-views.system-setup.login-settings.partials.login-settings-menu')

        <p class="k-aside-word k-aside-word--head"><x-k.icon name="key" :size="17" />{{ translate('only_those_who_know_the_address_find_the_door') }}</p>
        <div class="k-house-doors">
            <form action="{{route('admin.system-setup.login-settings.login-url-setup')}}" method="post" class="k-pane k-sheet k-house-door form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                @php($itsWord = getWebConfig('admin_login_url'))
                <x-k.scene name="door" :height="116" />
                <h2>{{ translate('door_of_the_owner') }}</h2>
                <p class="k-house-door__address"><a href="{{ url('/').'/login/' . $itsWord }}" target="_blank" rel="noopener" dir="ltr">{{ url('/').'/login/' }}<b>{{ $itsWord }}</b></a>
                    <button type="button" class="k-round k-round--small" data-k-copy="{{ url('/').'/login/' . $itsWord }}" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy_the_address') }}"><x-k.icon name="copy" :size="16" /></button></p>
                <x-k.field :label="translate('its_word_in_the_address')" for="admin_login_url" :hint="translate('one_word_without_spaces_or_slashes')" class="form-group" required>
                    <input type="text" class="form-control" name="url" id="admin_login_url" value="{{ $itsWord }}" dir="ltr" autocapitalize="none" autocomplete="off" spellcheck="false" data-required-msg="{{ translate('admin_login_url_is_required') }}" required>
                    <input type="hidden" name="type" value="admin_login_url">
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('move_the_door') }}</button>
            </form>
            <form action="{{route('admin.system-setup.login-settings.login-url-setup')}}" method="post" class="k-pane k-sheet k-house-door form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                @php($itsWord = getWebConfig('employee_login_url'))
                <x-k.scene name="door" :height="116" />
                <h2>{{ translate('door_of_the_team') }}</h2>
                <p class="k-house-door__address"><a href="{{ url('/').'/login/' . $itsWord }}" target="_blank" rel="noopener" dir="ltr">{{ url('/').'/login/' }}<b>{{ $itsWord }}</b></a>
                    <button type="button" class="k-round k-round--small" data-k-copy="{{ url('/').'/login/' . $itsWord }}" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy_the_address') }}"><x-k.icon name="copy" :size="16" /></button></p>
                <x-k.field :label="translate('its_word_in_the_address')" for="employee_login_url" :hint="translate('one_word_without_spaces_or_slashes')" class="form-group" required>
                    <input type="text" class="form-control" name="url" id="employee_login_url" value="{{ $itsWord }}" dir="ltr" autocapitalize="none" autocomplete="off" spellcheck="false" data-required-msg="{{ translate('employee_login_url_is_required') }}" required>
                    <input type="hidden" name="type" value="employee_login_url">
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('move_the_door') }}</button>
            </form>
        </div>
    </div>
    @include("layouts.admin.partials.offcanvas._login-url")
@endsection
