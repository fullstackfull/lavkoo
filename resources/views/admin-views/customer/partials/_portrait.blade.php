{{-- Who the customer is. Expects `customer`, `bought`, `name`. --}}
@php use App\Services\Address\AddressCountry; @endphp
<header class="k-portrait">
    @include('admin-views.customer.partials._face')
    <h2 class="k-portrait__name" dir="auto">{{ $name }}</h2>
    <p class="k-portrait__since">{{ translate('customer_since') }} {{ dateForItsReaders($customer['created_at'], 'j F Y') }}</p>
    @if ($customer['is_active'] != 1 || $customer['country'])
        <p class="k-portrait__tags">
            @if ($customer['is_active'] != 1)<x-k.badge tone="danger">{{ translate('blocked') }}</x-k.badge>@endif
            @if ($customer['country'])<span>{{ AddressCountry::readable($customer['country']) }}</span>@endif
        </p>
    @endif
    <p class="k-portrait__reach">
        @if (!empty($customer['phone']))<a dir="ltr" href="tel:{{ $customer['phone'] }}">{{ $customer['phone'] }}</a>@endif
        @if (!empty($customer['email']))<a dir="ltr" href="mailto:{{ $customer['email'] }}">{{ $customer['email'] }}</a>@endif
    </p>
    <a class="k-btn k-btn--secondary k-btn--sm" href="#profileUpdateOffcanvas" data-bs-toggle="offcanvas"><x-k.icon name="edit" :size="16" /> {{ translate('edit_the_details') }}</a>
</header>
