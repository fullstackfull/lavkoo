@extends('layouts.seller.app')

@section('title', translate('access_Denied'))

@php
    use App\Services\SellerCenter\Shell;

    /* The frame stays, so one keeps one's bearings and sees what is open to them. */
    $module = translate(explode('.', $permissions[0] ?? 'module')[0]);
@endphp

@section('content')
    <div class="k-shut">
        <x-k.empty scene="lock" :title="translate('this_door_is_not_open_to_you')" :text="translate('ask_an_owner_or_manager_to_grant_it')">
            <x-slot:action><a class="k-btn k-btn--primary" href="{{ Shell::route('seller.home') ?? url('vendor/dashboard') }}">{{ translate('back_to_the_overview') }}</a></x-slot:action>
        </x-k.empty>
        <p class="k-shut__asks">{{ translate('what_to_ask_for') }}: <b>{{ $module }}</b> @foreach ($permissions as $permission)<code dir="ltr">{{ $permission }}</code>@endforeach</p>
    </div>
@endsection
