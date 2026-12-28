@use('App\Services\Storefront\LonePage')
{{-- The ticket of a form has run out: nothing was sent, and the page is opened anew. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('Page_Expired')" :heading="translate('this_page_stood_open_too_long')" scene="ticket" shape="halves" code="419">
    <p>{{ translate('nothing_was_sent_open_it_again_and_send_once_more') }}</p>
    <x-slot:do>
        @if (LonePage::before())<x-lk.button kind="main" :href="LonePage::before()" icon="refresh">{{ translate('open_the_page_again') }}</x-lk.button>@endif
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
