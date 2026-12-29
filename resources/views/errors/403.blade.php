@use('App\Services\Storefront\LonePage')
{{-- Signed in, and still not allowed: the page says so in the words of whoever refused, when there are any. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('Forbidden')" :heading="translate('this_page_is_locked_for_you')" scene="lock" shape="arch" code="403">
    <p>{{ LonePage::whyItIsRefused($exception) }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
        @if (LonePage::before())<x-lk.button kind="line" :href="LonePage::before()">{{ translate('back_to_the_page_before') }}</x-lk.button>@endif
    </x-slot:do>
</x-lk.lone>
