@php use App\Services\Profiles\SocialNetworks; @endphp
@extends('layouts.member.app')

@section('title', translate('my_page'))

@section('content')
    @if ($member->may('words') || $member->may('pictures'))
        <form method="post" action="{{ route('member.page.save') }}" enctype="multipart/form-data" class="k-pane k-sheet">
            @csrf
            @if ($member->may('words'))<x-k.part :title="translate('what_the_page_says')">@include('admin-views.profiles._words')</x-k.part>@endif
            @if ($member->may('pictures'))<x-k.part :title="translate('pictures')">@include('admin-views.profiles._pictures')</x-k.part>@endif
            <x-k.save><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
        </form>
    @endif
    @if ($member->may('networks'))
        <form method="post" action="{{ route('member.networks.save') }}" class="k-pane k-sheet">
            @csrf
            <x-k.part :title="translate('my_accounts_on_networks')" :lead="app(SocialNetworks::class)->waitForTheShop() ? null : translate('they_stand_on_your_page_as_soon_as_you_save')">@include('admin-views.profiles._networks', ['networks' => $profile->networks ?? []])</x-k.part>
            <x-k.save><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
        </form>
    @endif
    @unless ($member->may('words') || $member->may('pictures') || $member->may('networks'))
        <x-k.pane class="k-people__room"><x-k.empty icon="lock" :title="translate('the_shop_writes_this_part_for_you')" :text="translate('ask_the_shop_when_something_has_to_change')" /></x-k.pane>
    @endunless
@endsection
