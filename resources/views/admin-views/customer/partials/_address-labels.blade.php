{{-- Where the parcels of the customer go, as the labels that are stuck on them; the whole of each is in the drawer. Expects `customer`, `addressCopies`, `incompleteAddressIds`. --}}
@php use App\Services\Address\AddressSnapshotLines; @endphp
<section class="k-labels" aria-labelledby="k-labels-title">
    <h2 class="k-title" id="k-labels-title">{{ translate('saved_addresses') }} <span class="k-num">{{ count($customer->addresses) }}</span></h2>
    @if ($customer->addresses->isEmpty())
        <p class="k-labels__none">{{ translate('no_address_is_saved') }}</p>
    @else
        <div class="k-labels__row">
            @foreach ($customer->addresses->take(3) as $address)
                <button type="button" class="k-label" data-bs-toggle="offcanvas" data-bs-target="#savedAddressOffcanvas">
                    <span class="k-label__kind">@include('admin-views.customer.partials._address-kind')@if (in_array($address['id'], $incompleteAddressIds, true))<x-k.badge tone="warning" :dot="false">{{ translate('address_needs_completion') }}</x-k.badge>@endif</span>
                    <b><bdi>{{ $address['contact_person_name'] }}</bdi></b>
                    <span><bdi>{{ $address['address'] }}</bdi></span>
                    <span class="k-label__place">@foreach (array_slice(AddressSnapshotLines::location($addressCopies[$address['id']] ?? []), 0, 3) as $line)<bdi>{{ $line['value'] }}</bdi>@endforeach</span>
                    <span class="k-label__phone k-num">{{ $address['phone'] }}</span>
                </button>
            @endforeach
        </div>
        <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="offcanvas" data-bs-target="#savedAddressOffcanvas">{{ translate('all_addresses_and_their_details') }}</button>
    @endif
</section>
