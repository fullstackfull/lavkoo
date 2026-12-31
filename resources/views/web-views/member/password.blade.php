@extends('layouts.member.app')

@section('title', translate('password'))

@section('content')
    <form method="post" action="{{ route('member.password.save') }}" class="k-pane k-sheet">
        @csrf
        <x-k.part :title="translate('choose_another_password')" :lead="translate('8_letters_or_more_with_a_big_and_a_small_letter_a_number_and_a_sign')">
            @foreach (['current_password' => [translate('your_password_now'), 'current-password'], 'password' => [translate('new_password'), 'new-password'], 'confirm_password' => [translate('confirm_password'), 'new-password']] as $name => [$label, $kind])
                <x-k.line :label="$label" :for="$name" kind="middle"><input class="form-control" type="password" id="{{ $name }}" name="{{ $name }}" maxlength="255" autocomplete="{{ $kind }}" required></x-k.line>
            @endforeach
        </x-k.part>
        <x-k.save making><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
    </form>
@endsection
