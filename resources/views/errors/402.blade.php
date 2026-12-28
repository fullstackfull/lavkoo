@use('App\Services\Storefront\LonePage')
{{-- What is asked for has not been paid yet. --}}
@php(LonePage::speak())
<x-lk.lone :title="translate('Payment_Required')" :heading="translate('this_has_not_been_paid_yet')" scene="receipt" code="402">
    <p>{{ translate('it_opens_once_the_payment_has_reached_us') }}</p>
    <x-slot:do><x-lk.button kind="main" :href="LonePage::home()">{{ translate('home') }}</x-lk.button></x-slot:do>
</x-lk.lone>
