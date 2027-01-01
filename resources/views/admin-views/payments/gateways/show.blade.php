@extends('layouts.admin.app')

@section('title', $row->name)

@php($tones = ['running' => 'success', 'stopped' => 'danger', 'old_settings' => 'warning', 'by_hand' => 'info', 'not_connected' => 'neutral'])

@section('content')
    <x-k.area name="payments" script />
    <div class="content container-fluid">
        <header class="k-pay-head">
            <a class="k-round" href="{{ route('admin.payments.gateways.index') }}" aria-label="{{ translate('payment_gateways') }}"><x-k.icon name="chevron-start" :directional="true" /></a>
            @include('admin-views.payments.gateways._logo', ['gateway' => $gateway, 'name' => $row->name])
            <div>
                <h1 class="k-page-head__title"><bdi>{{ $row->name }}</bdi></h1>
                <x-k.badge :tone="$tones[$row->state]">{{ \App\Services\Payments\Panel\WordsOfPaying::state($row->state) }}</x-k.badge>
            </div>
        </header>
        @include('admin-views.payments.gateways._head')

        <div class="k-pay-page">
            <nav class="k-pay-sections" aria-label="{{ translate('on_this_page') }}">
                @foreach ($sections as $one)
                    <a href="{{ route('admin.payments.gateways.show', ['gateway' => $gateway->key, 'section' => $one]) }}" @if ($one === $section) aria-current="page" @endif>{{ \App\Services\Payments\Panel\WordsOfPaying::section($one) }}</a>
                @endforeach
                @if (in_array('accounts', $sections, true) && ($gateway->provesItsCountries || $gateway->regions !== []))
                    <a href="{{ route('admin.payments.gateways.countries', ['gateway' => $gateway->key]) }}">{{ translate('countries_of_the_provider') }}</a>
                @endif
                {{-- The plans under the price have pages and settings of their own; their part draws the way to them. --}}
                @includeIf('admin-views.payments.gateways.plans._way-to', ['gateway' => $gateway])
            </nav>
            <div class="k-pay-page__work">
                @if ($gateway->limit)<p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ \App\Services\Payments\Panel\WordsOfPaying::named($gateway->limit) }}</span></p>@endif
                @include('admin-views.payments.gateways.sections._' . $section)
            </div>
        </div>
    </div>
@endsection
