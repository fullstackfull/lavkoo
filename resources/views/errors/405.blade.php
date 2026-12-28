@use('App\Services\Storefront\LonePage')
{{-- The address exists and was asked in a way it does not answer, as when a form address is opened by hand. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('Method_Not_Allowed')" :heading="translate('this_address_is_not_opened_this_way')" scene="pin" shape="arch" code="405">
    <p>{{ translate('the_page_takes_a_form_and_not_a_visit') }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
        @if (LonePage::before())<x-lk.button kind="line" :href="LonePage::before()">{{ translate('back_to_the_page_before') }}</x-lk.button>@endif
    </x-slot:do>
</x-lk.lone>
