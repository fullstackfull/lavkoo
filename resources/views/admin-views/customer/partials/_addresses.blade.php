{{-- Every address of the customer with all that is written in it. Expects `customer`, `addressCopies`, `incompleteAddressIds`. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Address\AddressSnapshotLines;
@endphp
<div class="offcanvas offcanvas-end" tabindex="-1" id="savedAddressOffcanvas" aria-labelledby="savedAddressOffcanvasLabel">
    <div class="offcanvas-header">
        <h3 id="savedAddressOffcanvasLabel">{{ translate('saved_addresses') }}</h3>
        <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
    </div>
    <div class="offcanvas-body k-places">
        @if ($customer->addresses->isEmpty())
            <x-k.empty scene="pin" :title="translate('no_address_is_saved')" />
        @else
            @foreach ($customer->addresses as $address)
                <article class="k-places__one">
                    <header>
                        <h4>@include('admin-views.customer.partials._address-kind')</h4>
                        <span>{{ translate($address['is_billing'] == 0 ? 'shipping_Address' : 'Billing_address') }}</span>
                        @if (in_array($address['id'], $incompleteAddressIds, true))
                            <x-k.badge tone="warning" :dot="false">{{ translate('address_needs_completion') }}</x-k.badge>
                        @endif
                    </header>
                    <dl>
                        <div><dt>{{ translate('Name') }}</dt><dd><bdi>{{ $address['contact_person_name'] }}</bdi></dd></div>
                        <div><dt>{{ translate('Phone') }}</dt><dd><bdi dir="ltr">{{ $address['phone'] }}</bdi></dd></div>
                        @if (!empty($address['email']))
                            <div><dt>{{ translate('Email') }}</dt><dd><bdi>{{ $address['email'] }}</bdi></dd></div>
                        @endif
                        @if (!empty($address['country']))
                            <div><dt>{{ translate('Country') }}</dt><dd>{{ AddressCountry::readable($address['country']) }}</dd></div>
                        @endif
                        @foreach (AddressSnapshotLines::location($addressCopies[$address['id']] ?? []) as $line)
                            <div><dt>{{ translate($line['label']) }}</dt><dd><bdi>{{ $line['value'] }}</bdi></dd></div>
                        @endforeach
                        <div><dt>{{ translate('Address') }}</dt><dd><bdi>{{ $address['address'] }}</bdi></dd></div>
                    </dl>
                </article>
            @endforeach
        @endif
    </div>
</div>
