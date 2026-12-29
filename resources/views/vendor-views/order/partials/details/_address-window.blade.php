{{-- Changes one address of the order under its map. Expects $order, $copy, $kind (shipping|billing), $window (its id), $heading, $canvas, $search, $ids (street, latitude, longitude), and the lists of countries and zip codes. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Address\AddressSnapshotLines;

    $savedCountry = $copy->country ?? null;
@endphp
<x-k.dialog :id="$window" size="wide" :title="$heading" :lead="translate('the_label_and_the_invoice_take_the_new_address')">
    <form class="k-packs__move" action="{{route('vendor.orders.address-update')}}" method="post">
        @csrf
        <input name="address_type" value="{{ $kind }}" hidden>
        <input name="order_id" value="{{$order->id}}" hidden>
        <input type="hidden" id="{{ $ids['latitude'] }}" name="latitude" value="{{$copy->latitude ?? 0}}" required readonly>
        <input type="hidden" id="{{ $ids['longitude'] }}" name="longitude" value="{{$copy->longitude ?? 0}}" required readonly>
        <div class="modal-body">
            @if(getWebConfig('map_api_status') ==1)
                <div class="k-order__map">
                    <input id="{{ $search }}" class="form-control" type="text" title="{{translate('search_your_location_here')}}" placeholder="{{translate('search_here')}}"/>
                    <div id="{{ $canvas }}"></div>
                </div>
            @endif
            <div class="k-order__fields">
                <x-k.field :label="translate('contact_person_name')" :for="$window . '-person'" required>
                    <input type="text" name="name" id="{{ $window }}-person" class="form-control" value="{{$copy->contact_person_name ?? ''}}" dir="auto" required>
                </x-k.field>
                <x-k.field :label="translate('phone_number')" :for="$window . '-phone'" required>
                    <input class="form-control" type="tel" id="{{ $window }}-phone" value="{{$copy->phone ?? ''}}" name="phone_number" required>
                </x-k.field>
                <x-k.field class="is-whole" :label="translate('country')" :for="$window . '-country'">
                    <select name="country" id="{{ $window }}-country" class="form-control">
                        @forelse(AddressCountry::inTheLanguageOfThePage(countries: $countries) as $country)
                            <option value="{{ $country['name'] }}" {{ $country['name'] == $savedCountry || ($unifiedAddress && AddressCountry::isSaudi($country['name']) && AddressCountry::isSaudi($savedCountry)) ? 'selected'  : ''}}>{{ $country['label'] }}</option>
                        @empty
                            <option value="">{{ translate('no_country_to_deliver') }}</option>
                        @endforelse
                    </select>
                </x-k.field>
                <div class="col-md-3"@if($unifiedAddress) data-ua-other @endif>
                    <x-k.field :label="translate('city')" :for="$window . '-city'" required>
                        <input type="text" name="city" id="{{ $window }}-city" value="{{$copy->city ?? ''}}" class="form-control" dir="auto" required>
                    </x-k.field>
                </div>
                <div class="col-md-3"@if($unifiedAddress) data-ua-other @endif>
                    <x-k.field :label="translate('zip')" :for="$window . '-zip'" :required="!$unifiedAddress">
                        @if($zipRestrictStatus == 1)
                            <select name="zip" id="{{ $window }}-zip" class="form-control" data-live-search="true" @if(!$unifiedAddress) required @endif>
                                @forelse($zipCodes as $code)
                                    <option value="{{ $code->zipcode }}"{{ $code->zipcode == ($copy->zip ?? null) ? 'selected'  : ''}}>{{ $code->zipcode }}</option>
                                @empty
                                    <option value="">{{ translate('no_zip_to_deliver') }}</option>
                                @endforelse
                            </select>
                        @else
                            <input type="text" class="form-control" value="{{$copy->zip ?? ''}}" id="{{ $window }}-zip" name="zip" {{ $unifiedAddress ? '' : 'required' }}>
                        @endif
                    </x-k.field>
                </div>
                @if($unifiedAddress)
                    <div class="is-whole">
                        @include('partials.address._unified-address-fields', ['address' => $copy, 'ui' => 'bs4', 'idPrefix' => 'order-' . $kind, 'countrySelector' => 'select[name="country"]', 'notice' => AddressSnapshotLines::completionNotice($copy)])
                    </div>
                @endif
                <x-k.field class="is-whole" :label="translate($unifiedAddress ? 'address_street_details' : 'address')" :for="$ids['street']">
                    <textarea name="address" id="{{ $ids['street'] }}" rows="3" class="form-control" dir="auto">{{$copy->address ?? ''}}</textarea>
                </x-k.field>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{translate('cancel')}}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('save_the_address') }}</button>
        </div>
    </form>
</x-k.dialog>
