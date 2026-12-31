@use('App\Services\Address\AddressCountry')
@use('App\Services\Address\AddressSnapshot')
@use('App\Services\Address\AddressSnapshotLines')

@extends('layouts.front-end.app')

@section('title', translate('addresses'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/address.css') }}">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    @php
        $default_location = \App\Services\Storefront\WhereAMapOpens::chosen(getWebConfig(name: 'default_location'));
        $stamps = ['home' => 'home', 'office' => 'building', 'permanent' => 'bookmark'];
    @endphp
    <x-lk.area name="forms" script />
    <x-lk.room :title="translate('addresses')">
        @if ($shippingAddresses->count() > 0)
            <x-slot:end><x-lk.button kind="main" icon="plus" id="add_new_address" data-lk-open="address-new">{{ translate('add_address') }}</x-lk.button></x-slot:end>
            <ul class="lk-labels">
                @foreach ($shippingAddresses as $shippingAddress)
                    <li class="lk-label">
                        <span class="lk-label__stamp" aria-hidden="true"><x-lk.icon :name="$stamps[strtolower((string) $shippingAddress['address_type'])] ?? 'pin'" /></span>
                        <h2>{{ addressTypeName(type: $shippingAddress['address_type']) }}</h2>
                        <small>{{ translate($shippingAddress['is_billing'] == 1 ? 'Billing_address' : 'shipping_address') }}</small>
                        @if (in_array($shippingAddress->id, $incomplete_address_ids))
                            <a class="lk-label__todo" href="{{ route('address-edit', $shippingAddress->id) }}"><x-lk.icon name="alert" />{{ translate('address_needs_completion') }}</a>
                        @endif
                        <address>
                            <strong><bdi>{{ $shippingAddress['contact_person_name'] }}</bdi></strong>
                            <span><bdi>{{ $shippingAddress['address'] }}</bdi></span>
                            @if ($unified_address)
                                @foreach (AddressSnapshotLines::location(AddressSnapshot::build($shippingAddress)) as $line)
                                    <span>{{ translate($line['label']) }}: <bdi>{{ $line['value'] }}</bdi></span>
                                @endforeach
                            @else
                                <span>{{ translate('city') }}: <bdi>{{ $shippingAddress['city'] }}</bdi></span>
                                @if (filled($shippingAddress['zip']))<span>{{ translate('zip_code') }}: <bdi>{{ $shippingAddress['zip'] }}</bdi></span>@endif
                            @endif
                            <span>{{ AddressCountry::readable(country: $shippingAddress['country']) }}</span>
                            <span><bdi dir="ltr">{{ $shippingAddress['phone'] }}</bdi></span>
                        </address>
                        <div class="lk-label__do">
                            <x-lk.button kind="quiet" small icon="edit" :href="route('address-edit', $shippingAddress->id)">{{ translate('edit') }}</x-lk.button>
                            @if ($shippingAddress->is_default)
                                <span class="lk-label__first"><x-lk.icon name="check" />{{ translate('offered_first') }}</span>
                            @elseif ($shippingAddresses->count() > 1)
                                <form action="{{ route('address-default') }}" method="post">@csrf
                                    <input type="hidden" name="id" value="{{ $shippingAddress->id }}">
                                    <x-lk.button kind="quiet" small type="submit">{{ translate('offer_this_first') }}</x-lk.button>
                                </form>
                            @endif
                            <x-lk.button kind="text" small class="remove-address-by-modal" :data-link="route('address-delete', ['id' => $shippingAddress->id])">{{ translate('delete') }}</x-lk.button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <x-lk.empty scene="pin" :title="translate('where_shall_we_bring_your_order')" :text="translate('keep_your_home_or_your_work_here_and_the_checkout_knows_the_way')">
                <x-lk.button kind="main" icon="plus" id="add_new_address" data-lk-open="address-new">{{ translate('add_address') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </x-lk.room>

    <x-lk.window id="address-new" :title="translate('add_new_address')" wide="760" :data-lk-now="$errors->any() || session()->hasOldInput('address') ? '' : null">
        <form action="{{route('address-store')}}" method="post" id="address-new-form" class="lk-address" data-lk-waits data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
            @csrf
            @if ($errors->any())<x-lk.notice kind="wrong">{{ $errors->first() }}</x-lk.notice>@endif
            @include('web-views.partials.address._account-address-form', [
                'address' => null, 'phoneId' => 'phone', 'idPrefix' => 'new', 'latitude' => $default_location['lat'] ?? 0, 'longitude' => $default_location['lng'] ?? 0,
                'offeredCountries' => $countries, 'offeredZipCodes' => $zip_codes,
            ])
        </form>
        <x-slot:foot>
            <x-lk.button kind="main" type="submit" form="address-new-form">{{ translate('save_this_address') }}</x-lk.button>
            <x-lk.button kind="text" data-lk-shut>{{ translate('cancel') }}</x-lk.button>
        </x-slot:foot>
    </x-lk.window>
    @if ($unified_address)
        @include('partials.address._unified-address-script')
    @endif
@endsection

@push('script')
    @if ($unified_address)
        @include('web-views.partials.address._storefront-address-guard', ['forms' => [
            ['form' => '#address-new-form', 'country' => 'select[name=country]', 'street' => '#address', 'phone' => '#phone'],
        ]])
    @endif
    @php($mapOpens = \App\Services\Storefront\WhereAMapOpens::at())
    @include('web-views.partials.address._account-address-map', ['latitude' => $mapOpens['lat'], 'longitude' => $mapOpens['lng']])
@endpush

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
