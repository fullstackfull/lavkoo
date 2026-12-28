@use('App\Services\Storefront\LonePage')
{{-- Who is not signed in stands before the door, and the key is the sign-in. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('Unauthorized')" :heading="translate('this_page_asks_who_you_are')" scene="door" shape="arch" code="401">
    <p>{{ translate('sign_in_and_it_opens') }}</p>
    <x-slot:do>
        @if (!LonePage::panel() && Route::has('customer.auth.login'))<x-lk.button kind="main" :href="route('customer.auth.login')">{{ translate('sign_in') }}</x-lk.button>@endif
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
