{{-- Who is served: the name at the head of the receipt. The till replaces this part when another customer is chosen. --}}
@use('App\Services\Address\AddressCountry')
@php
    $isKnown = $summaryData['currentCustomer'] != 'Walk-In Customer';
    $customer = $isKnown ? ($summaryData['currentCustomerData'] ?? null) : null;
    $livesAt = $customer?->street_address && $customer?->city && $customer?->country ? sideBySide([$customer->street_address, $customer->city, AddressCountry::readable(country: $customer->country)]) : null;
@endphp
@if ($customer)
    <x-k.avatar :name="$customer->f_name . ' ' . $customer->l_name" />
    <p class="k-served"><b><bdi>{{ $customer->f_name . ' ' . $customer->l_name }}</bdi></b><a href="tel:{{ $customer->phone }}" dir="ltr">{{ $customer->phone }}</a>@if ($livesAt)<span dir="auto" title="{{ $livesAt }}">{{ $livesAt }}</span>@endif</p>
@else
    <span class="k-served__mark"><x-k.icon name="smile" :size="20" /></span>
    <p class="k-served"><b>{{ translate('Walk-In-Customer') }}</b><span>{{ translate('the_sale_is_written_without_a_name') }}</span></p>
@endif
