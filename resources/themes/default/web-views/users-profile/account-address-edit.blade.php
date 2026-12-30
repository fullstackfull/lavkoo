@extends('layouts.front-end.app')

@section('title', translate('change_the_address'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/address.css') }}">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.area name="forms" script />
    <x-lk.room :title="translate('change_the_address')" :back="translate('addresses')" :backTo="route('account-address')">
        <form action="{{route('address-update')}}" method="post" class="lk-address lk-pane" data-lk-waits data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
            @csrf
            <input type="hidden" name="id" value="{{ $shippingAddress->id }}">
            @include('web-views.partials.address._account-address-form', [
                'address' => $shippingAddress, 'phoneId' => 'own_phone', 'idPrefix' => 'edit', 'latitude' => $shippingAddress->latitude, 'longitude' => $shippingAddress->longitude,
                'offeredCountries' => $country_restrict_status ? $delivery_countries : COUNTRIES, 'offeredZipCodes' => $delivery_zipcodes,
            ])
            <div class="lk-address__end">
                <x-lk.button kind="main" type="submit">{{ translate('save_Changes') }}</x-lk.button>
                <x-lk.button kind="text" :href="route('account-address')">{{ translate('cancel') }}</x-lk.button>
            </div>
        </form>
    </x-lk.room>
    @if ($unified_address)
        @include('partials.address._unified-address-script')
    @endif
@endsection

@push('script')
    @if ($unified_address)
        @include('web-views.partials.address._storefront-address-guard', ['forms' => [
            ['form' => 'form[action$="account-address-update"]', 'country' => 'select[name=country]', 'street' => '#address', 'phone' => '#own_phone'],
        ]])
    @endif
    @php($mapOpens = \App\Services\Storefront\WhereAMapOpens::at($shippingAddress->latitude, $shippingAddress->longitude))
    @include('web-views.partials.address._account-address-map', ['latitude' => $mapOpens['lat'], 'longitude' => $mapOpens['lng']])
@endpush

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
